<?php

declare(strict_types=1);

namespace app\core\db;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\BooleanTypecastBehavior;
use app\core\behaviors\SoftDeleteBehavior;
use DateTimeImmutable;
use Throwable;
use Yii;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord as YiiActiveRecord;
use yii\db\IntegrityException;

/**
 * Base class of the app's models. Behaviors are switched on by column, so a table gets what its
 * columns ask for, and each behavior is given its column names here:
 *
 * | Column                      | Behavior                                                          |
 * | --------------------------- | ----------------------------------------------------------------- |
 * | `created_at`, `updated_at`  | `timestamp`: set on insert / update (timestamptz)                 |
 * | `created_by`, `updated_by`  | `blameable`: the signed-in user's id (null in the console)        |
 * | `deleted_at`                | SoftDeleteBehavior: delete() sets it, hardDelete() removes the row |
 *
 * find() leaves soft-deleted rows out (ActiveQuery). Every model is audited (AuditLogBehavior);
 * one that isn't unsets it:
 *
 * ```php
 * public function behaviors(): array
 * {
 *     $behaviors = parent::behaviors();
 *     unset($behaviors[AuditLogBehavior::NAME]);
 *
 *     return $behaviors;
 * }
 * ```
 *
 * Booleans are typecast from their `boolean` rules. A model with a `version` column returns it
 * from optimisticLock(), and a stale update throws StaleObjectException (a 409). fields() is the
 * model's own: what clients see, dates through DateHelper. Gii's template writes both.
 *
 * @property-read SoftDeleteBehavior|null $softDeleteBehavior
 * @property-read bool $isSoftDeleted
 */
abstract class ActiveRecord extends YiiActiveRecord
{
    public const string CREATED_AT = 'created_at';
    public const string UPDATED_AT = 'updated_at';
    public const string CREATED_BY = 'created_by';
    public const string UPDATED_BY = 'updated_by';
    public const string DELETED_AT = 'deleted_at';
    public const string VERSION = 'version';

    /**
     * @return ActiveQuery<static>
     * @throws InvalidConfigException
     */
    public static function find(): ActiveQuery
    {
        /** @var ActiveQuery<static> */
        return Yii::createObject(ActiveQuery::class, [static::class]);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function behaviors(): array
    {
        $behaviors = [
            BooleanTypecastBehavior::NAME => BooleanTypecastBehavior::class,
        ];

        $createdAt = $this->hasAttribute(self::CREATED_AT) ? self::CREATED_AT : false;
        $updatedAt = $this->hasAttribute(self::UPDATED_AT) ? self::UPDATED_AT : false;
        if ($createdAt !== false || $updatedAt !== false) {
            $behaviors['timestamp'] = [
                'class' => TimestampBehavior::class,
                'createdAtAttribute' => $createdAt,
                'updatedAtAttribute' => $updatedAt,
                // The columns are timestamptz: an ISO string, not TimestampBehavior's time().
                'value' => self::now(...),
            ];
        }

        $createdBy = $this->hasAttribute(self::CREATED_BY) ? self::CREATED_BY : false;
        $updatedBy = $this->hasAttribute(self::UPDATED_BY) ? self::UPDATED_BY : false;
        if ($createdBy !== false || $updatedBy !== false) {
            // Its default value is the signed-in user's id, and null without a `user` component.
            $behaviors['blameable'] = [
                'class' => BlameableBehavior::class,
                'createdByAttribute' => $createdBy,
                'updatedByAttribute' => $updatedBy,
            ];
        }

        if ($this->hasAttribute(self::DELETED_AT)) {
            $behaviors[SoftDeleteBehavior::NAME] = [
                'class' => SoftDeleteBehavior::class,
                'softDeleteAttributeValues' => [self::DELETED_AT => self::now(...)],
                'restoreAttributeValues' => [self::DELETED_AT => null],
                'touchAttributes' => array_values(array_filter([$updatedAt, $updatedBy], is_string(...))),
            ];
        }

        $behaviors[AuditLogBehavior::NAME] = [
            'class' => AuditLogBehavior::class,
            'ignored' => [self::CREATED_AT, self::UPDATED_AT, self::CREATED_BY, self::UPDATED_BY, self::VERSION],
        ];

        return $behaviors;
    }

    /**
     * A new record starts at version 0, so its first update matches the row: the column's
     * default isn't loaded into the model.
     *
     * @param bool $insert
     */
    public function beforeSave($insert): bool
    {
        $lock = $this->optimisticLock();
        if ($insert && $lock !== null && $this->getAttribute($lock) === null) {
            $this->setAttribute($lock, 0);
        }

        return parent::beforeSave($insert);
    }

    /**
     * Soft-deletes when the model has soft delete, deletes the row otherwise.
     *
     * @throws Throwable
     */
    public function delete(): false|int
    {
        return $this->softDeleteBehavior?->softDelete() ?? parent::delete();
    }

    /**
     * Marks the row deleted.
     *
     * @throws InvalidCallException when the model has no soft delete
     * @throws Throwable
     */
    public function softDelete(): false|int
    {
        $behavior = $this->softDeleteBehavior ?? throw new InvalidCallException(static::class . ' has no soft delete.');

        return $behavior->softDelete();
    }

    /**
     * Deletes the row, even when the model supports soft delete.
     *
     * @throws Throwable
     */
    public function hardDelete(): false|int
    {
        return parent::delete();
    }

    /**
     * Deletes the row when nothing points at it, and soft-deletes it when a foreign key keeps it
     * in place. The attempt runs in a savepoint, so the failed delete doesn't abort the caller's
     * transaction.
     *
     * @throws Throwable
     */
    public function safeDelete(): false|int
    {
        $softDelete = $this->softDeleteBehavior;
        if (!$softDelete instanceof SoftDeleteBehavior) {
            return parent::delete();
        }
        try {
            /** @var false|int */
            return static::getDb()->transaction(fn(): false|int => parent::delete());
        } catch (IntegrityException) {
            return $softDelete->softDelete();
        }
    }

    /**
     * Reloads the row, soft-deleted or not.
     */
    public function refresh(): bool
    {
        $query = static::find()->withDeleted();
        $table = key($query->getTablesUsedInFrom());
        $condition = [];
        foreach ($this->getPrimaryKey(true) as $name => $value) {
            $condition["$table.$name"] = $value;
        }

        $record = $query->andWhere($condition)->one();

        return $record !== null && $this->refreshInternal($record);
    }

    /**
     * The soft-delete behavior, or null on a model without soft delete.
     */
    public function getSoftDeleteBehavior(): ?SoftDeleteBehavior
    {
        $behavior = $this->getBehavior(SoftDeleteBehavior::NAME);

        return $behavior instanceof SoftDeleteBehavior ? $behavior : null;
    }

    public function getIsSoftDeleted(): bool
    {
        return $this->softDeleteBehavior?->isDeleted() ?? false;
    }

    private static function now(): string
    {
        return new DateTimeImmutable()->format('Y-m-d H:i:s.uP');
    }
}
