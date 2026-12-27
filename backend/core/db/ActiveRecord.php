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
 * Base class of the app's models. Every model gets the same behaviors, for the columns the
 * migration template (`Migration`'s column sets) gives every table:
 *
 * | Key                                | Behavior                                                         |
 * | ---------------------------------- | ---------------------------------------------------------------- |
 * | BooleanTypecastBehavior::NAME      | booleans typecast from their `boolean` rules                     |
 * | `timestamp`                        | `created_at`, `updated_at` set on insert / update (timestamptz)  |
 * | `blameable`                        | `created_by`, `updated_by`: the signed-in user's id, or null     |
 * | SoftDeleteBehavior::NAME           | `deleted_at`: delete() sets it, hardDelete() removes the row     |
 * | AuditLogBehavior::NAME             | each insert, update and delete written to `audit_log`            |
 *
 * A model whose table lacks a behavior's columns, or that isn't audited, unsets it (a forgotten
 * one fails on the first save):
 *
 * ```php
 * public function behaviors(): array
 * {
 *     $behaviors = parent::behaviors();
 *     unset($behaviors['blameable'], $behaviors[AuditLogBehavior::NAME]);
 *
 *     return $behaviors;
 * }
 * ```
 *
 * find() leaves soft-deleted rows out (ActiveQuery::notDeleted(); withDeleted() and deleted()
 * change it). A model with a `version` column returns it from optimisticLock(), and a stale update
 * throws StaleObjectException (a 409). fields() is the model's own: what clients see, dates
 * through DateHelper. Gii's template writes both.
 *
 * @property-read SoftDeleteBehavior|null $softDeleteBehavior
 * @property-read bool $isSoftDeleted
 */
abstract class ActiveRecord extends YiiActiveRecord
{
    /**
     * @return ActiveQuery<static>
     * @throws InvalidConfigException
     */
    public static function find(): ActiveQuery
    {
        /** @var ActiveQuery<static> $query */
        $query = Yii::createObject(ActiveQuery::class, [static::class]);

        return $query->notDeleted();
    }

    /**
     * @return array<int|string, mixed>
     */
    public function behaviors(): array
    {
        return [
            BooleanTypecastBehavior::NAME => BooleanTypecastBehavior::class,
            'timestamp' => [
                'class' => TimestampBehavior::class,
                // The columns are timestamptz: a time string the model can send back at once, not
                // TimestampBehavior's time() nor an Expression (which stays in the model until a
                // refresh).
                'value' => self::now(...),
            ],
            // Its default value is the signed-in user's id, and null without a `user` component.
            'blameable' => ['class' => BlameableBehavior::class],
            SoftDeleteBehavior::NAME => [
                'class' => SoftDeleteBehavior::class,
                'softDeleteAttributeValues' => ['deleted_at' => self::now(...)],
                'restoreAttributeValues' => ['deleted_at' => null],
                'touchAttributes' => ['updated_at', 'updated_by'],
            ],
            AuditLogBehavior::NAME => [
                'class' => AuditLogBehavior::class,
                'ignored' => ['created_at', 'updated_at', 'created_by', 'updated_by', 'version'],
            ],
        ];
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
