<?php

declare(strict_types=1);

namespace app\core\db;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\BooleanTypecastBehavior;
use app\core\behaviors\SoftDeleteBehavior;
use DateTimeImmutable;
use DateTimeInterface;
use Throwable;
use Yii;
use yii\base\InvalidConfigException;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord as YiiActiveRecord;
use yii\db\Expression;
use yii\db\IntegrityException;

/**
 * Base class of the app's models. Conventions switch features on by column, so a table gets
 * what its columns ask for and nothing else:
 *
 * | Column                      | Feature                                                          |
 * | --------------------------- | ---------------------------------------------------------------- |
 * | `created_at`, `updated_at`  | Set on insert / update (timestamptz)                             |
 * | `created_by`, `updated_by`  | The signed-in user's id (null in the console)                    |
 * | `deleted_at`                | Soft delete: delete() sets it; forceDelete() removes the row     |
 * | `version`                   | Optimistic locking: a stale update throws, answered with a 409   |
 *
 * Soft delete can use other columns (a flag, a status): replace the `softDelete` behavior with
 * one configured for them (SoftDeleteBehavior).
 *
 * Every model is audited (AuditLogBehavior) unless it sets `$audited = false`. Booleans are
 * typecast from their `boolean` rules. Timestamp columns are serialized as ISO 8601.
 */
abstract class ActiveRecord extends YiiActiveRecord
{
    public const string CREATED_AT = 'created_at';
    public const string UPDATED_AT = 'updated_at';
    public const string CREATED_BY = 'created_by';
    public const string UPDATED_BY = 'updated_by';
    public const string DELETED_AT = 'deleted_at';
    public const string VERSION = 'version';

    /** Whether changes to this model are written to the audit log. */
    protected static bool $audited = true;

    /**
     * A new record starts with its columns' database defaults (`version` 0, `active` true...),
     * so it serializes, and updates after insert, like the row it becomes. The defaults are
     * typecast: PostgreSQL's schema reports an integer's default as a string ("0").
     *
     * @throws InvalidConfigException
     */
    public function init(): void
    {
        parent::init();
        if ($this->getIsNewRecord()) {
            // Only the defaults: a value set through the constructor is left for validation.
            $unset = array_keys(array_filter($this->getAttributes(), static fn(mixed $value): bool => $value === null));
            $this->loadDefaultValues();
            $columns = static::getTableSchema()->columns;
            foreach ($unset as $name) {
                $value = $this->getAttribute($name);
                if ($value !== null && !$value instanceof Expression && isset($columns[$name])) {
                    $this->setAttribute($name, $columns[$name]->phpTypecast($value));
                }
            }
        }
    }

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
     * @throws InvalidConfigException
     */
    public static function hasColumn(string $name): bool
    {
        return static::getTableSchema()->getColumn($name) !== null;
    }

    public static function isAudited(): bool
    {
        return static::$audited;
    }

    /**
     * @return array<int|string, mixed>
     * @throws InvalidConfigException
     */
    public function behaviors(): array
    {
        $behaviors = [
            'booleanTypecast' => BooleanTypecastBehavior::class,
        ];

        $createdAt = static::hasColumn(self::CREATED_AT) ? self::CREATED_AT : false;
        $updatedAt = static::hasColumn(self::UPDATED_AT) ? self::UPDATED_AT : false;
        if ($createdAt !== false || $updatedAt !== false) {
            $behaviors['timestamp'] = [
                'class' => TimestampBehavior::class,
                'createdAtAttribute' => $createdAt,
                'updatedAtAttribute' => $updatedAt,
                // The columns are timestamptz: an ISO string, not TimestampBehavior's time().
                'value' => static fn(): string => new DateTimeImmutable()->format('Y-m-d H:i:s.uP'),
            ];
        }

        $createdBy = static::hasColumn(self::CREATED_BY) ? self::CREATED_BY : false;
        $updatedBy = static::hasColumn(self::UPDATED_BY) ? self::UPDATED_BY : false;
        if ($createdBy !== false || $updatedBy !== false) {
            // Its default value is the signed-in user's id, and null without a `user` component.
            $behaviors['blameable'] = [
                'class' => BlameableBehavior::class,
                'createdByAttribute' => $createdBy,
                'updatedByAttribute' => $updatedBy,
            ];
        }

        if (static::hasColumn(self::DELETED_AT)) {
            $behaviors[SoftDeleteBehavior::NAME] = SoftDeleteBehavior::class;
        }
        if (static::$audited) {
            $behaviors['audit'] = AuditLogBehavior::class;
        }

        return $behaviors;
    }

    /**
     * @throws InvalidConfigException
     */
    public function optimisticLock(): ?string
    {
        return static::hasColumn(self::VERSION) ? self::VERSION : null;
    }

    /**
     * Soft-deletes when the model has the `softDelete` behavior, deletes the row otherwise.
     *
     * @throws Throwable
     */
    public function delete(): false|int
    {
        return $this->getSoftDeleteBehavior()?->softDelete() ?? parent::delete();
    }

    /**
     * Deletes the row, even when the model supports soft delete.
     *
     * @throws Throwable
     */
    public function forceDelete(): false|int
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
        $softDelete = $this->getSoftDeleteBehavior();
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
     * The soft-delete behavior, or null on a model without soft delete.
     */
    public function getSoftDeleteBehavior(): ?SoftDeleteBehavior
    {
        $behavior = $this->getBehavior(SoftDeleteBehavior::NAME);

        return $behavior instanceof SoftDeleteBehavior ? $behavior : null;
    }

    public function isSoftDeleted(): bool
    {
        return $this->getSoftDeleteBehavior()?->isDeleted() ?? false;
    }

    /**
     * The attributes, with timestamp columns as ISO 8601 (2026-12-14T13:54:19+00:00) whether
     * they were just set or read from the database.
     *
     * @return array<int|string, string|callable>
     * @throws InvalidConfigException
     */
    public function fields(): array
    {
        // Every column, in the table's order (parent::fields() follows the order the
        // attributes were set in, which init()'s defaults would put first).
        $columns = $this->attributes();
        $fields = array_combine($columns, $columns);
        foreach (static::getTableSchema()->columns as $name => $column) {
            if ($column->type === 'timestamp' || $column->type === 'datetime') {
                $fields[$name] = static fn(self $model): ?string => self::isoDate($model->getAttribute($name));
            }
        }

        return $fields;
    }

    private static function isoDate(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }
        // Null, or a database default not yet applied (now()) on an unsaved record.
        if (!is_string($value) || $value === '') {
            return null;
        }

        return new DateTimeImmutable($value)->format(DATE_ATOM);
    }
}
