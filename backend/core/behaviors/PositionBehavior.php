<?php

declare(strict_types=1);

namespace app\core\behaviors;

use app\core\db\ActiveRecord;
use yii\base\Behavior;
use yii\base\InvalidCallException;
use yii\db\AfterSaveEvent;
use yii\db\BaseActiveRecord;
use yii\db\Expression;

use function array_key_exists;

/**
 * Keeps an integer column as a 1..n order within each group of rows (the steps of one
 * checklist), after yii2tech/ar-position.
 *
 * - Insert: a new row goes where its `position` asks (the rows from there on move down one), or
 *   last when it asks for nothing, for less than 1 or for more than the group has.
 * - Update: a changed `position` moves the row there (clamped to 1..n), shifting the rows in
 *   between (below 1 means first); a changed group attribute takes it out of the old group, closing the gap, and puts it
 *   in the new one like an insert. So a client reorders with a plain PATCH `{"position": 1}`.
 * - Delete: the rows after it move up one. A soft-deleted row leaves the order (its position
 *   becomes null) and a restored one rejoins it last.
 * - moveTo(), moveFirst(), moveLast(), movePrevious() and moveNext() save just the position.
 *
 * Each change runs in a transaction (it's a TransactionalBehavior) and takes a PostgreSQL
 * advisory lock on the group, so concurrent changes to one group, inserts included, happen one
 * after the other. Rows this moves are updated directly: their `version` and `updated_at` don't
 * change, and records already loaded keep their old position until reloaded.
 *
 * The column is a nullable integer: Migration::positionColumn() and, to catch any duplicate the
 * code misses, addPositionConstraint(). Group columns should be NOT NULL: a unique constraint
 * never treats two NULLs as equal.
 *
 * @extends Behavior<ActiveRecord>
 */
final class PositionBehavior extends Behavior implements TransactionalBehavior
{
    /** The largest value a PostgreSQL integer holds: a requested position is clamped to it before saving. */
    private const int MAX = 2_147_483_647;

    public string $attribute = 'position';

    /** @var list<string> The columns that split rows into groups with their own order; none means one order for the table. */
    public array $groupAttributes = [];

    /**
     * @return array<string, string>
     */
    public function events(): array
    {
        return [
            BaseActiveRecord::EVENT_BEFORE_INSERT => 'beforeSave',
            BaseActiveRecord::EVENT_BEFORE_UPDATE => 'beforeSave',
            BaseActiveRecord::EVENT_AFTER_INSERT => 'afterInsert',
            BaseActiveRecord::EVENT_AFTER_UPDATE => 'afterUpdate',
            BaseActiveRecord::EVENT_AFTER_DELETE => 'afterDelete',
            SoftDeleteBehavior::EVENT_AFTER_SOFT_DELETE => 'afterSoftDelete',
            SoftDeleteBehavior::EVENT_AFTER_RESTORE => 'afterRestore',
        ];
    }

    public function moveTo(int $position): bool
    {
        $record = $this->record();
        $record->setAttribute($this->attribute, max(1, $position));

        return $record->save(false, [$this->attribute]);
    }

    public function moveFirst(): bool
    {
        return $this->moveTo(1);
    }

    public function moveLast(): bool
    {
        return $this->moveTo(PHP_INT_MAX);
    }

    public function movePrevious(): bool
    {
        return $this->moveTo($this->current() - 1);
    }

    public function moveNext(): bool
    {
        return $this->moveTo($this->current() + 1);
    }

    /**
     * Keeps the requested position within the column's range; the real one is set after the save.
     * Below 1 means no particular place for a new row (it goes last) and the first place for an
     * existing one.
     */
    public function beforeSave(): void
    {
        $record = $this->record();
        $requested = $this->requested();
        if ($requested === null) {
            return;
        }
        if ($requested < 1) {
            $record->setAttribute($this->attribute, $record->getIsNewRecord() ? null : 1);
        } elseif ($requested > self::MAX) {
            $record->setAttribute($this->attribute, self::MAX);
        }
    }

    public function afterInsert(AfterSaveEvent $event): void
    {
        $group = $this->groupOf($this->record()->getAttributes($this->groupAttributes));
        $this->lock([$group]);
        $this->place($group, $this->requested());
    }

    public function afterUpdate(AfterSaveEvent $event): void
    {
        $record = $this->record();
        if ($record->isSoftDeleted()) {
            return;
        }
        $changed = $event->changedAttributes;
        $groupChanged = array_intersect_key($changed, array_flip($this->groupAttributes)) !== [];
        if (!$groupChanged && !array_key_exists($this->attribute, $changed)) {
            return;
        }

        $old = $this->oldValue($changed);
        $newGroup = $this->groupOf($record->getAttributes($this->groupAttributes));
        if ($groupChanged) {
            $oldValues = $record->getAttributes($this->groupAttributes);
            foreach ($this->groupAttributes as $attribute) {
                if (array_key_exists($attribute, $changed)) {
                    $oldValues[$attribute] = $changed[$attribute];
                }
            }
            $oldGroup = $this->groupOf($oldValues);
            $this->lock([$oldGroup, $newGroup]);
            if ($old !== null) {
                $this->shift($oldGroup, ['>', $this->attribute, $old], -1);
            }
            // Last in the new group, unless the same save asked for a position.
            $this->place($newGroup, array_key_exists($this->attribute, $changed) ? $this->requested() : null);

            return;
        }

        $this->lock([$newGroup]);
        if ($old === null) {
            $this->place($newGroup, $this->requested());

            return;
        }
        $target = min(max(1, $this->requested() ?? $old), $this->count($newGroup) + 1);
        if ($target < $old) {
            $this->shift($newGroup, ['and', ['>=', $this->attribute, $target], ['<', $this->attribute, $old]], 1);
        } elseif ($target > $old) {
            $this->shift($newGroup, ['and', ['>', $this->attribute, $old], ['<=', $this->attribute, $target]], -1);
        }
        $this->write($target);
    }

    public function afterDelete(): void
    {
        $position = $this->current();
        if ($position > 0) {
            $group = $this->groupOf($this->record()->getAttributes($this->groupAttributes));
            $this->lock([$group]);
            $this->shift($group, ['>', $this->attribute, $position], -1);
        }
    }

    public function afterSoftDelete(): void
    {
        $this->afterDelete();
        $this->write(null);
    }

    public function afterRestore(): void
    {
        $group = $this->groupOf($this->record()->getAttributes($this->groupAttributes));
        $this->lock([$group]);
        $this->place($group, null);
    }

    /**
     * Puts the row, already saved, at $requested in $group (last when null or past the end),
     * moving the rows from there on down one.
     *
     * @param array<string, mixed> $group
     */
    private function place(array $group, ?int $requested): void
    {
        $count = $this->count($group);
        $target = $requested === null || $requested < 1 || $requested > $count ? $count + 1 : $requested;
        if ($target <= $count) {
            $this->shift($group, ['>=', $this->attribute, $target], 1);
        }
        $this->write($target);
    }

    /**
     * The positioned rows of $group other than this one.
     *
     * @param array<string, mixed> $group
     */
    private function count(array $group): int
    {
        return (int) $this->record()::find()
            ->andWhere($group)
            ->andWhere(['not', [$this->attribute => null]])
            ->andWhere($this->notThisRow())
            ->count();
    }

    /**
     * @param array<string, mixed> $group
     * @param array<int, mixed> $condition
     */
    private function shift(array $group, array $condition, int $by): void
    {
        $record = $this->record();
        $record::updateAll(
            [$this->attribute => new Expression($record::getDb()->quoteColumnName($this->attribute) . ($by > 0 ? ' + ' : ' - ') . abs($by))],
            ['and', $group, $condition, $this->notThisRow()],
        );
    }

    private function write(?int $position): void
    {
        $record = $this->record();
        if ($record->getAttribute($this->attribute) !== $position || $record->getOldAttribute($this->attribute) !== $position) {
            $record->updateAttributes([$this->attribute => $position]);
        }
    }

    /**
     * Serializes changes to these groups until the transaction ends. The keys are taken in a
     * fixed order, so two moves between the same groups can't deadlock.
     *
     * @param list<array<string, mixed>> $groups
     */
    private function lock(array $groups): void
    {
        $record = $this->record();
        $keys = [];
        foreach ($groups as $group) {
            $keys[] = $record::tableName() . ':' . json_encode($group, JSON_THROW_ON_ERROR);
        }
        $keys = array_values(array_unique($keys));
        sort($keys);
        foreach ($keys as $key) {
            $record::getDb()->createCommand('SELECT pg_advisory_xact_lock(hashtextextended(:key, 0))', [':key' => $key])->execute();
        }
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function groupOf(array $values): array
    {
        $group = [];
        foreach ($this->groupAttributes as $attribute) {
            $group[$attribute] = $values[$attribute] ?? null;
        }
        ksort($group);

        return $group;
    }

    /**
     * @return array<int, mixed>
     */
    private function notThisRow(): array
    {
        $record = $this->record();
        $condition = ['or'];
        foreach ($record->getPrimaryKey(true) as $column => $value) {
            $condition[] = ['<>', $column, $value];
        }

        return $condition;
    }

    private function requested(): ?int
    {
        $value = $this->record()->getAttribute($this->attribute);

        return is_numeric($value) ? (int) $value : null;
    }

    private function current(): int
    {
        return $this->requested() ?? 0;
    }

    /**
     * The position before the save: from the changed attributes when it changed.
     *
     * @param array<string, mixed> $changed
     */
    private function oldValue(array $changed): ?int
    {
        $value = array_key_exists($this->attribute, $changed) ? $changed[$this->attribute] : $this->record()->getAttribute($this->attribute);

        return is_numeric($value) ? (int) $value : null;
    }

    private function record(): ActiveRecord
    {
        return $this->owner ?? throw new InvalidCallException(self::class . ' is not attached to a record.');
    }
}
