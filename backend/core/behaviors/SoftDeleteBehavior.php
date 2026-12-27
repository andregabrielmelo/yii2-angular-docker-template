<?php

declare(strict_types=1);

namespace app\core\behaviors;

use app\core\db\ActiveRecord;
use BackedEnum;
use Closure;
use DateTimeImmutable;
use Throwable;
use yii\base\Behavior;
use yii\base\Component;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\base\ModelEvent;
use yii\db\AfterSaveEvent;

/**
 * Soft delete: instead of removing a row, delete() sets some of its columns ("deleted" values),
 * and restore() sets them back. ActiveRecord attaches it, as `softDelete`, to every table with a
 * `deleted_at` column, which it sets to the current time; ActiveQuery's notDeleted() and
 * onlyDeleted() filter on whatever values the behavior is configured with.
 *
 * Each change raises a before event (cancellable through ModelEvent::$isValid) and an after event
 * (an AfterSaveEvent with the changed attributes), which the audit log and PositionBehavior use.
 * It runs in a transaction, events included: what the handlers write commits or rolls back with
 * the row. It saves through save(), so `updated_at`, `updated_by` and `version` change with it,
 * and a stale `version` throws.
 *
 * Another column, replacing the default after `...parent::behaviors()`:
 *
 * ```php
 * SoftDeleteBehavior::NAME => [
 *     'class' => SoftDeleteBehavior::class,
 *     'softDeleteAttributeValues' => ['is_deleted' => true],
 *     'restoreAttributeValues' => ['is_deleted' => false],
 * ],
 * ```
 *
 * Or a status:
 *
 * ```php
 * SoftDeleteBehavior::NAME => [
 *     'class' => SoftDeleteBehavior::class,
 *     'softDeleteAttributeValues' => ['status' => Status::Deleted],
 *     'restoreAttributeValues' => ['status' => Status::Active],
 * ],
 * ```
 *
 * Both are required: the restore values are also what notDeleted() matches, so they are never
 * guessed. Values may be scalars, null, backed enums (stored as their value) or closures taking
 * the model.
 * Other callables are values, not computed: wrap one in a closure, `strtotime(...)`.
 *
 * A model that implements SoftDeleteHooks gets its hook methods called too. Deciding whether to
 * remove a row instead is the model's: ActiveRecord::forceDelete() and safeDelete().
 *
 * @extends Behavior<ActiveRecord>
 */
final class SoftDeleteBehavior extends Behavior
{
    /** The name ActiveRecord attaches the behavior with. */
    public const string NAME = 'softDelete';

    /**
     * @event ModelEvent raised before a row is marked deleted. Set ModelEvent::$isValid to false
     * to cancel it.
     */
    public const string EVENT_BEFORE_SOFT_DELETE = 'beforeSoftDelete';

    /**
     * @event AfterSaveEvent raised after a row is marked deleted, with the old values of the
     * attributes that changed.
     */
    public const string EVENT_AFTER_SOFT_DELETE = 'afterSoftDelete';

    /**
     * @event ModelEvent raised before a row is restored. Set ModelEvent::$isValid to false to
     * cancel it.
     */
    public const string EVENT_BEFORE_RESTORE = 'beforeRestore';

    /**
     * @event AfterSaveEvent raised after a row is restored, with the old values of the attributes
     * that changed.
     */
    public const string EVENT_AFTER_RESTORE = 'afterRestore';

    /**
     * What a soft delete sets: `[attribute => value]`. Leave both lists empty for `deleted_at`: the
     * current time, restored to null.
     *
     * @var array<string, scalar|BackedEnum|Closure(ActiveRecord): mixed|null>
     */
    public array $softDeleteAttributeValues = [];

    /**
     * What a restore sets, for the same attributes: `[attribute => value]`. Rows that match these
     * values are the ones notDeleted() returns.
     *
     * @var array<string, scalar|BackedEnum|Closure(ActiveRecord): mixed|null>
     */
    public array $restoreAttributeValues = [];

    /**
     * @throws InvalidConfigException
     */
    public function init(): void
    {
        parent::init();
        if ($this->softDeleteAttributeValues === [] && $this->restoreAttributeValues === []) {
            $this->softDeleteAttributeValues = [
                ActiveRecord::DELETED_AT => static fn(): string => new DateTimeImmutable()->format('Y-m-d H:i:s.uP'),
            ];
            $this->restoreAttributeValues = [ActiveRecord::DELETED_AT => null];
        }
        // Same names, in any order.
        if (array_diff_key($this->restoreAttributeValues, $this->softDeleteAttributeValues) !== [] || array_diff_key($this->softDeleteAttributeValues, $this->restoreAttributeValues) !== []) {
            throw new InvalidConfigException(self::class . ' needs a restore value for each soft-delete value, and no other.');
        }
    }

    /**
     * Checks the configuration against the model, so a mistake fails when the model is created.
     *
     * @param Component $owner
     *
     * @throws InvalidConfigException
     */
    public function attach($owner): void
    {
        if (!$owner instanceof ActiveRecord) {
            throw new InvalidConfigException(self::class . ' can only be attached to an ' . ActiveRecord::class . '.');
        }
        foreach (array_keys($this->softDeleteAttributeValues) as $name) {
            if (!$owner->hasAttribute($name)) {
                throw new InvalidConfigException(sprintf('%s has no attribute "%s" to soft-delete with.', $owner::class, $name));
            }
        }

        parent::attach($owner);
    }

    /**
     * Marks the record deleted.
     *
     * @return false|int 1|false 1 when the row is (or already was) marked, false when a hook or an event
     *                 cancelled it
     *
     * @throws Throwable a stale `version` (StaleObjectException), or a handler's exception
     */
    public function softDelete(): false|int
    {
        if ($this->isDeleted()) {
            return 1;
        }

        return $this->change($this->softDeleteAttributeValues, $this->beforeSoftDelete(...), $this->afterSoftDelete(...));
    }

    /**
     * Whether the record is soft-deleted: any of its attributes differs from its restore value.
     */
    public function isDeleted(): bool
    {
        return array_any($this->restoreAttributeValues, fn(int|float|string|bool|BackedEnum|Closure|null $value, $name): bool => !self::same($this->record()->getAttribute($name), $this->resolve($value)));
    }

    /**
     * Compares an attribute with a configured value; an attribute set from a request may be a
     * string ("0") where the configured value is an int or a bool.
     */
    private static function same(mixed $actual, mixed $expected): bool
    {
        if ($actual === $expected) {
            return true;
        }
        if (!is_scalar($actual) || !is_scalar($expected)) {
            return false;
        }

        return (string) $actual === (string) $expected;
    }

    private function record(): ActiveRecord
    {
        return $this->owner ?? throw new InvalidCallException(self::class . ' is not attached to a record.');
    }

    /**
     * @param scalar|BackedEnum|Closure(ActiveRecord): mixed|null $value
     */
    private function resolve(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Closure => $value($this->record()),
            $value instanceof BackedEnum => $value->value,
            default => $value,
        };
    }

    /**
     * @param array<string, scalar|BackedEnum|Closure(ActiveRecord): mixed|null> $values
     * @param Closure(): bool $before
     * @param Closure(array<string, mixed>): void $after
     *
     * @return false|int 1|false
     *
     * @throws Throwable
     */
    private function change(array $values, Closure $before, Closure $after): false|int
    {
        /** @var 1|false */
        return $this->record()::getDb()->transaction(function () use ($values, $before, $after): false|int {
            if (!$before()) {
                return false;
            }

            $record = $this->record();
            $old = $record->getOldAttributes();
            foreach ($values as $name => $value) {
                $record->setAttribute($name, $this->resolve($value));
            }
            // Through save(), so the timestamp, blame and version columns change with it.
            $attributes = array_keys($values);
            foreach ([ActiveRecord::UPDATED_AT, ActiveRecord::UPDATED_BY] as $column) {
                if ($record::hasColumn($column)) {
                    $attributes[] = $column;
                }
            }
            if (!$record->save(false, $attributes)) {
                return false;
            }
            $after(array_intersect_key($old, $values));

            return 1;
        });
    }

    /**
     * Brings a soft-deleted record back.
     *
     * @return false|int 1|false 1 when the row is (or already was) visible, false when a hook or an event
     *                 cancelled it
     *
     * @throws Throwable a stale `version` (StaleObjectException), or a handler's exception
     */
    public function restore(): false|int
    {
        if (!$this->isDeleted()) {
            return 1;
        }

        return $this->change($this->restoreAttributeValues, $this->beforeRestore(...), $this->afterRestore(...));
    }

    /**
     * The condition for soft-deleted rows.
     *
     * @param string $alias the table name or alias to qualify the columns with
     *
     * @return array{0: 'not', 1: array<string, mixed>}
     */
    public function deletedCondition(string $alias): array
    {
        return ['not', $this->notDeletedCondition($alias)];
    }

    /**
     * The condition for rows that are not soft-deleted.
     *
     * @param string $alias the table name or alias to qualify the columns with
     *
     * @return array<string, mixed>
     */
    public function notDeletedCondition(string $alias): array
    {
        $condition = [];
        foreach ($this->restoreAttributeValues as $name => $value) {
            $condition["$alias.$name"] = $this->resolve($value);
        }

        return $condition;
    }

    private function beforeSoftDelete(): bool
    {
        return $this->before(self::EVENT_BEFORE_SOFT_DELETE, static fn(SoftDeleteHooks $record): bool => $record->beforeSoftDelete());
    }

    /**
     * The model's hook first, then the event, as ActiveRecord::beforeSave() does.
     *
     * @param Closure(SoftDeleteHooks): bool $hook
     */
    private function before(string $name, Closure $hook): bool
    {
        $record = $this->record();
        if ($record instanceof SoftDeleteHooks && !$hook($record)) {
            return false;
        }
        $event = new ModelEvent();
        $record->trigger($name, $event);

        return $event->isValid;
    }

    /**
     * @param array<string, mixed> $changedAttributes
     */
    private function afterSoftDelete(array $changedAttributes): void
    {
        $this->after(self::EVENT_AFTER_SOFT_DELETE, $changedAttributes, static fn(SoftDeleteHooks $record) => $record->afterSoftDelete());
    }

    /**
     * @param array<string, mixed> $changedAttributes
     * @param Closure(SoftDeleteHooks): void $hook
     */
    private function after(string $name, array $changedAttributes, Closure $hook): void
    {
        $record = $this->record();
        if ($record instanceof SoftDeleteHooks) {
            $hook($record);
        }
        $record->trigger($name, new AfterSaveEvent(['changedAttributes' => $changedAttributes]));
    }

    private function beforeRestore(): bool
    {
        return $this->before(self::EVENT_BEFORE_RESTORE, static fn(SoftDeleteHooks $record): bool => $record->beforeRestore());
    }

    /**
     * @param array<string, mixed> $changedAttributes
     */
    private function afterRestore(array $changedAttributes): void
    {
        $this->after(self::EVENT_AFTER_RESTORE, $changedAttributes, static fn(SoftDeleteHooks $record) => $record->afterRestore());
    }
}
