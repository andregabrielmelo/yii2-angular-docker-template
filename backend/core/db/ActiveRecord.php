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
 * find() returns every row, as Yii's does. ActiveQuery's notDeleted() and deleted() select by the
 * conditions notDeletedCondition() and deletedCondition() give: `deleted_at` is null or not, when
 * the model has soft delete. A model that soft-deletes through other columns overrides both.
 * ActiveController and SearchModel add notDeleted(), so the API never shows a deleted row.
 *
 * A model with a `version` column returns it from optimisticLock() and defaults it to 0 in its
 * rules (a new record doesn't load the column's default); a stale update throws
 * StaleObjectException (a 409). fields() is the model's own: what clients see, dates through
 * DateHelper. Gii's template writes all three.
 */
abstract class ActiveRecord extends YiiActiveRecord
{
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
     * The condition ActiveQuery::notDeleted() adds, its columns qualified with $alias; null when
     * every row counts (no soft delete).
     *
     * @return array<mixed>|null
     */
    public static function notDeletedCondition(string $alias): ?array
    {
        return self::hasSoftDelete() ? ["$alias.deleted_at" => null] : null;
    }

    /**
     * The condition ActiveQuery::deleted() adds, its columns qualified with $alias; null when no
     * row is deleted (no soft delete).
     *
     * @return array<mixed>|null
     */
    public static function deletedCondition(string $alias): ?array
    {
        return self::hasSoftDelete() ? ['not', ["$alias.deleted_at" => null]] : null;
    }

    private static function hasSoftDelete(): bool
    {
        return static::instance()->getBehavior(SoftDeleteBehavior::NAME) instanceof SoftDeleteBehavior;
    }

    private static function now(): string
    {
        return new DateTimeImmutable()->format('Y-m-d H:i:s.uP');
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
     * Deletes the row, even when the model supports soft delete.
     *
     * @throws Throwable
     */
    public function hardDelete(): false|int
    {
        return parent::delete();
    }

    /**
     * Soft-deletes when the model has soft delete, deletes the row otherwise.
     *
     * @throws Throwable
     */
    public function delete(): false|int
    {
        $behavior = $this->getBehavior(SoftDeleteBehavior::NAME);

        return $behavior instanceof SoftDeleteBehavior ? $behavior->softDelete() : parent::delete();
    }

    /**
     * Marks the row deleted.
     *
     * @throws InvalidCallException when the model has no soft delete
     * @throws Throwable
     */
    public function softDelete(): false|int
    {
        $behavior = $this->getBehavior(SoftDeleteBehavior::NAME);
        if (!$behavior instanceof SoftDeleteBehavior) {
            throw new InvalidCallException(static::class . ' has no soft delete.');
        }

        return $behavior->softDelete();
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
        $softDelete = $this->getBehavior(SoftDeleteBehavior::NAME);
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
}
