<?php

declare(strict_types=1);

namespace app\core\behaviors;

use app\core\db\ActiveRecord;
use BackedEnum;
use Closure;
use Throwable;
use yii\base\Behavior;
use yii\base\Component;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\base\ModelEvent;
use yii\db\AfterSaveEvent;

/**
 * Soft delete: instead of removing a row, delete() sets some of its columns ("deleted" values),
 * and restore() sets them back. ActiveRecord attaches it to every model as SoftDeleteBehavior::NAME,
 * with `deleted_at` set to the current time; a model whose table has no such column unsets it or
 * replaces it. ActiveQuery's scopes (notDeleted(), deleted(), withDeleted()) select rows by the
 * values the behavior is configured with.
 *
 * Each change raises a before event (cancellable through ModelEvent::$isValid) and an after event
 * (an AfterSaveEvent with the changed attributes), which the audit log and PositionBehavior use.
 * It runs in a transaction, events included: what the handlers write commits or rolls back with
 * the row. It saves through save(), with $touchAttributes, so `updated_at`, `updated_by` and the
 * optimistic lock change with it, and a stale version throws.
 *
 * Another column, replacing ActiveRecord's after `...parent::behaviors()` (add `touchAttributes`
 * for the columns other behaviors set on update):
 *
 * ```php
 * SoftDeleteBehavior::NAME => [
 *     'class' => SoftDeleteBehavior::class,
 *     'softDeleteAttributeValues' => ['is_deleted' => true],
 *     'restoreAttributeValues' => ['is_deleted' => false],
 * ],
 * ```
 *
 * Or a status. By default notDeleted() would match only `active` and deleted() only `deleted`,
 * leaving `archived` rows in neither; here archived rows still count as not deleted:
 *
 * ```php
 * SoftDeleteBehavior::NAME => [
 *     'class' => SoftDeleteBehavior::class,
 *     'softDeleteAttributeValues' => ['status' => Status::Deleted],
 *     'restoreAttributeValues' => ['status' => Status::Active],
 *     'notDeletedCondition' => ['not', ['status' => Status::Deleted->value]],
 * ],
 * ```
 *
 * Both value lists are required, there are no defaults. Values may be scalars, null, backed enums
 * (stored as their value) or closures taking the model; other callables are values, not
 * computed: wrap one in a closure, `strtotime(...)`. The scopes derive their conditions from
 * them: notDeleted() matches the restore values; deleted() matches the soft-delete values, and a
 * closure's attribute as not null (its restore value must be null). Set deletedCondition or
 * notDeletedCondition when that isn't the right predicate.
 *
 * Deciding whether to remove a row instead is the model's: ActiveRecord::hardDelete() and
 * safeDelete().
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
     * What a soft delete sets: `[attribute => value]`. Required.
     *
     * @var array<string, scalar|BackedEnum|Closure(ActiveRecord): mixed|null>
     */
    public array $softDeleteAttributeValues = [];

    /**
     * What a restore sets, for the same attributes: `[attribute => value]`. Required.
     *
     * @var array<string, scalar|BackedEnum|Closure(ActiveRecord): mixed|null>
     */
    public array $restoreAttributeValues = [];

    /**
     * @var list<string> Attributes saved with each change because other behaviors set them on
     * update (`updated_at`, `updated_by`).
     */
    public array $touchAttributes = [];

    /**
     * @var array<mixed>|null The condition ActiveQuery::deleted() selects, a Yii condition whose
     * hash columns (also inside `and`, `or`, `not`) it qualifies; null derives it from
     * $softDeleteAttributeValues.
     */
    public ?array $deletedCondition = null;

    /**
     * @var array<mixed>|null The condition ActiveQuery::notDeleted() selects; null derives it from
     * $restoreAttributeValues.
     */
    public ?array $notDeletedCondition = null;

    /**
     * @throws InvalidConfigException
     */
    public function init(): void
    {
        parent::init();
        if ($this->softDeleteAttributeValues === []) {
            throw new InvalidConfigException(self::class . ' needs softDeleteAttributeValues and restoreAttributeValues.');
        }
        // Same names, in any order.
        if (array_diff_key($this->restoreAttributeValues, $this->softDeleteAttributeValues) !== [] || array_diff_key($this->softDeleteAttributeValues, $this->restoreAttributeValues) !== []) {
            throw new InvalidConfigException(self::class . ' needs a restore value for each soft-delete value, and no other.');
        }
    }

    /**
     * Its columns aren't checked here but when used: ActiveRecord attaches it to every model, and a
     * model whose table lacks them (or Gii's wrapper of the base class) unsets it; a forgotten one
     * fails on its first query, soft delete or restore, naming the column.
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

        parent::attach($owner);
    }

    /**
     * Marks the record deleted.
     *
     * @return false|int 1|false 1 when the row is (or already was) marked, false when an event cancelled it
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
     *
     * @throws InvalidConfigException when the model has no such attribute (softDelete() and
     * restore() check here first)
     */
    public function isDeleted(): bool
    {
        $record = $this->record();
        foreach (array_keys($this->restoreAttributeValues) as $name) {
            if (!$record->hasAttribute($name)) {
                throw new InvalidConfigException(sprintf('%s has no attribute "%s" to soft-delete with: unset SoftDeleteBehavior::NAME or configure it.', $record::class, $name));
            }
        }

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
     * A configured value as it's stored: a closure's result, an enum's value.
     *
     * @param scalar|BackedEnum|Closure(ActiveRecord): mixed|null $value
     */
    public function resolve(mixed $value): mixed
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
            $attributes = [...array_keys($values), ...$this->touchAttributes];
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
     * @return false|int 1|false 1 when the row is (or already was) visible, false when an event cancelled it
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

    private function beforeSoftDelete(): bool
    {
        return $this->before(self::EVENT_BEFORE_SOFT_DELETE);
    }

    private function before(string $name): bool
    {
        $event = new ModelEvent();
        $this->record()->trigger($name, $event);

        return $event->isValid;
    }

    /**
     * @param array<string, mixed> $changedAttributes
     */
    private function afterSoftDelete(array $changedAttributes): void
    {
        $this->after(self::EVENT_AFTER_SOFT_DELETE, $changedAttributes);
    }

    /**
     * @param array<string, mixed> $changedAttributes
     */
    private function after(string $name, array $changedAttributes): void
    {
        $this->record()->trigger($name, new AfterSaveEvent(['changedAttributes' => $changedAttributes]));
    }

    private function beforeRestore(): bool
    {
        return $this->before(self::EVENT_BEFORE_RESTORE);
    }

    /**
     * @param array<string, mixed> $changedAttributes
     */
    private function afterRestore(array $changedAttributes): void
    {
        $this->after(self::EVENT_AFTER_RESTORE, $changedAttributes);
    }
}
