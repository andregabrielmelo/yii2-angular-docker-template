<?php

declare(strict_types=1);

namespace app\core\db;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\BooleanTypecastBehavior;
use app\core\behaviors\SoftDeleteBehavior;
use app\core\behaviors\TransactionalBehavior;
use app\core\web\CurrentUser;
use DateTimeImmutable;
use DateTimeInterface;
use Yii;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord as YiiActiveRecord;
use yii\db\Expression;

use function is_string;

/**
 * Base class of the app's models. Conventions switch features on by column, so a table gets
 * what its columns ask for and nothing else:
 *
 * | Column                      | Feature                                                          |
 * | --------------------------- | ---------------------------------------------------------------- |
 * | `created_at`, `updated_at`  | Set on insert / update (timestamptz)                             |
 * | `created_by`, `updated_by`  | The signed-in user's id                                          |
 * | `deleted_at`                | Soft delete: delete() sets it; forceDelete() removes the row     |
 * | `version`                   | Optimistic locking: a stale update throws, answered with a 409    |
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
     */
    public static function find(): ActiveQuery
    {
        /** @var ActiveQuery<static> */
        return Yii::createObject(ActiveQuery::class, [static::class]);
    }

    public static function hasColumn(string $name): bool
    {
        return static::getTableSchema()->getColumn($name) !== null;
    }

    public static function isAudited(): bool
    {
        return static::$audited;
    }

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
                'value' => static fn(): string => new DateTimeImmutable()->format('Y-m-d H:i:s.uP'),
            ];
        }

        $createdBy = static::hasColumn(self::CREATED_BY) ? self::CREATED_BY : false;
        $updatedBy = static::hasColumn(self::UPDATED_BY) ? self::UPDATED_BY : false;
        if ($createdBy !== false || $updatedBy !== false) {
            $behaviors['blameable'] = [
                'class' => BlameableBehavior::class,
                'createdByAttribute' => $createdBy,
                'updatedByAttribute' => $updatedBy,
                'value' => CurrentUser::id(...),
            ];
        }

        if (static::hasColumn(self::DELETED_AT)) {
            $behaviors['softDelete'] = SoftDeleteBehavior::class;
        }
        if (static::$audited) {
            $behaviors['audit'] = AuditLogBehavior::class;
        }

        return $behaviors;
    }

    /**
     * Also true for every operation when a TransactionalBehavior is attached.
     *
     * @param int $operation one of the OP_ constants
     */
    public function isTransactional($operation): bool
    {
        // @phpstan-ignore cast.useless (Yii documents bool but returns the bitmask's int)
        if ((bool) parent::isTransactional($operation)) {
            return true;
        }
        foreach ($this->getBehaviors() as $behavior) {
            if ($behavior instanceof TransactionalBehavior) {
                return true;
            }
        }

        return false;
    }

    public function optimisticLock(): ?string
    {
        return static::hasColumn(self::VERSION) ? self::VERSION : null;
    }

    /**
     * Soft-deletes when the table has `deleted_at`, deletes the row otherwise.
     */
    public function delete(): false|int
    {
        $softDelete = $this->getBehavior('softDelete');
        if ($softDelete instanceof SoftDeleteBehavior) {
            return $softDelete->softDelete();
        }

        return parent::delete();
    }

    /**
     * Deletes the row, even when the model supports soft delete.
     */
    public function forceDelete(): false|int
    {
        return parent::delete();
    }

    public function isSoftDeleted(): bool
    {
        return static::hasColumn(self::DELETED_AT) && $this->getAttribute(self::DELETED_AT) !== null;
    }

    /**
     * The attributes, with timestamp columns as ISO 8601 (2026-12-14T13:54:19+00:00) whether
     * they were just set or read from the database.
     *
     * @return array<int|string, string|callable>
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
