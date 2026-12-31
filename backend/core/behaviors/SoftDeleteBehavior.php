<?php

declare(strict_types=1);

namespace app\core\behaviors;

use app\core\helpers\DateHelper;
use Closure;
use Throwable;
use yii\base\Behavior;
use yii\base\Event;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\base\ModelEvent;
use yii\db\ActiveRecord;

/**
 * Soft delete: softDelete() marks a row deleted instead of removing it, restore() marks it back.
 * Only a model that keeps its deleted rows attaches it, with SoftDeleteQueryBehavior on its query
 * for the notDeleted() and deleted() scopes (ADR 018). Ported from yii2tech/ar-softdelete and
 * cornernote/yii2-softdelete, without what nothing here uses (hard and "safe" deletes, a
 * replaced delete()).
 *
 * ```php
 * public function behaviors(): array
 * {
 *     return [...parent::behaviors(), SoftDeleteBehavior::NAME => SoftDeleteBehavior::class];
 * }
 *
 * // Yii's DeleteAction calls delete(), and answers 500 when it returns false.
 * public function delete(): false|int
 * {
 *     return $this->softDelete() ? 1 : false;
 * }
 * ```
 *
 * By default a deleted row has `deleted_at` set to the current time (a timestamptz) and a kept one
 * has it null; $softDeleteAttributeValues and $restoreAttributeValues change that, for the same
 * attributes. The restore values are plain values the query behavior turns into conditions, and
 * compared strictly with the attributes as the model holds them (typecast by their columns).
 *
 * Each change saves through save(), without validation, with the attributes and $touchAttributes:
 * the timestamp, blame and audit behaviors run, a model with optimisticLock() bumps its version
 * once, and a stale version throws StaleObjectException. It runs in a transaction with its events:
 * EVENT_BEFORE_SOFT_DELETE and EVENT_BEFORE_RESTORE (ModelEvents: set $isValid to false to cancel,
 * and what their handlers wrote rolls back), EVENT_AFTER_SOFT_DELETE and EVENT_AFTER_RESTORE. Both
 * are idempotent: a row already deleted (or kept) is left alone, with no event and no save.
 *
 * @extends Behavior<ActiveRecord>
 */
final class SoftDeleteBehavior extends Behavior
{
    /** The name models attach the behavior with. */
    public const string NAME = 'softDelete';

    public const string EVENT_BEFORE_SOFT_DELETE = 'beforeSoftDelete';
    public const string EVENT_AFTER_SOFT_DELETE = 'afterSoftDelete';
    public const string EVENT_BEFORE_RESTORE = 'beforeRestore';
    public const string EVENT_AFTER_RESTORE = 'afterRestore';

    /**
     * What softDelete() sets, `[attribute => value]`; a closure is called with the record. null
     * means `deleted_at` set to the current time.
     *
     * @var array<string, scalar|Closure(ActiveRecord): mixed|null>|null
     */
    public ?array $softDeleteAttributeValues = null;

    /**
     * What restore() sets, for the same attributes, and what a kept row holds: scalars or null,
     * since SoftDeleteQueryBehavior turns them into conditions.
     *
     * @var array<string, mixed>
     */
    public array $restoreAttributeValues = ['deleted_at' => null];

    /**
     * @var list<string> Attributes saved with each change because other behaviors set them on
     *     update; a column the table lacks is never dirty, so it is skipped.
     */
    public array $touchAttributes = ['updated_at', 'updated_by'];

    /**
     * @throws InvalidConfigException
     */
    public function init(): void
    {
        parent::init();
        $this->softDeleteAttributeValues ??= ['deleted_at' => DateHelper::now(...)];

        $deleted = array_keys($this->softDeleteAttributeValues);
        $restored = array_keys($this->restoreAttributeValues);
        sort($deleted);
        sort($restored);
        if ($deleted === [] || $deleted !== $restored) {
            throw new InvalidConfigException(self::class . ' needs $softDeleteAttributeValues and $restoreAttributeValues for the same attributes.');
        }
        foreach ($this->restoreAttributeValues as $attribute => $value) {
            if ($value !== null && !is_scalar($value)) {
                throw new InvalidConfigException(self::class . "::\$restoreAttributeValues['$attribute'] must be a scalar or null.");
            }
        }
    }

    /**
     * Whether the record is marked deleted: an attribute differs from its restore value.
     */
    public function getIsDeleted(): bool
    {
        $owner = $this->record();
        return array_any($this->restoreAttributeValues, fn($value, $attribute): bool => $owner->getAttribute($attribute) !== $value);
    }

    /**
     * Marks the record deleted.
     *
     * @return bool false when an EVENT_BEFORE_SOFT_DELETE handler or a beforeSave() cancelled it;
     *     true once the record is deleted, or when it already was
     *
     * @throws Throwable
     */
    public function softDelete(): bool
    {
        if ($this->getIsDeleted()) {
            return true;
        }

        return $this->change(self::EVENT_BEFORE_SOFT_DELETE, $this->softDeleteAttributeValues ?? [], self::EVENT_AFTER_SOFT_DELETE);
    }

    /**
     * Marks the record kept again.
     *
     * @return bool false when an EVENT_BEFORE_RESTORE handler or a beforeSave() cancelled it;
     *     true once the record is restored, or when it wasn't deleted
     *
     * @throws Throwable
     */
    public function restore(): bool
    {
        if (!$this->getIsDeleted()) {
            return true;
        }

        return $this->change(self::EVENT_BEFORE_RESTORE, $this->restoreAttributeValues, self::EVENT_AFTER_RESTORE);
    }

    /**
     * Raises $before, sets $values and saves them, then raises $after, in one transaction.
     *
     * @param array<string, scalar|Closure(ActiveRecord): mixed|null> $values
     *
     * @throws Throwable
     */
    private function change(string $before, array $values, string $after): bool
    {
        $owner = $this->record();
        $transaction = $owner::getDb()->beginTransaction();
        try {
            $event = new ModelEvent();
            $owner->trigger($before, $event);
            if (!$event->isValid) {
                $transaction->rollBack();

                return false;
            }

            foreach ($values as $attribute => $value) {
                $owner->setAttribute($attribute, $value instanceof Closure ? $value($owner) : $value);
            }
            if (!$owner->save(false, [...array_keys($values), ...$this->touchAttributes])) {
                $transaction->rollBack();

                return false;
            }

            $owner->trigger($after, new Event());
            $transaction->commit();

            return true;
        } catch (Throwable $e) {
            $transaction->rollBack();

            throw $e;
        }
    }

    private function record(): ActiveRecord
    {
        return $this->owner ?? throw new InvalidCallException(self::class . ' is not attached to a record.');
    }
}
