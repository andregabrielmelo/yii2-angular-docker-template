<?php

declare(strict_types=1);

namespace app\core\behaviors;

use JsonException;
use yii\base\Behavior;
use yii\base\InvalidCallException;
use yii\db\ActiveRecord;
use yii\db\AfterSaveEvent;
use yii\db\BaseActiveRecord;
use yii\db\Exception;
use yii\db\Expression;

/**
 * Keeps an integer column as a 1..n order within each group of rows (the steps of one
 * checklist), after yii2tech/ar-position.
 *
 * - Insert: a new row goes where its `position` asks (the rows from there on move down one), or
 *   last when it asks for nothing, for less than 1 or for more than the group has.
 * - Update: a changed `position` moves the row there (clamped to 1..n), shifting the rows in
 *   between (below 1 means first); a changed group attribute takes it out of the old group,
 *   closing the gap, and puts it in the new one like an insert. So a client reorders with a plain
 *   PATCH `{"position": 1}`.
 * - Delete: the rows after it move up one. When the owner has a SoftDeleteBehavior, a
 *   soft-deleted row leaves the order (its position becomes null) and a restored
 *   one rejoins it last.
 * - moveTo(), moveFirst(), moveLast(), movePrevious() and moveNext() save just the position, so
 *   they shift the other rows the same way, and return false when the row didn't move.
 * - currentPosition, countGroupRecords, isFirst, isLast, findPrevious(), findNext(), findFirst()
 *   and findLast() read the row's place and its neighbours; rows without a position never count.
 *
 * Each change takes a PostgreSQL advisory lock on the group, held until the transaction ends, so
 * the model's saves and deletes must run in one: its transactions() returns
 * `[Model::SCENARIO_DEFAULT => self::OP_ALL]` (a change outside a transaction throws). With the lock, so concurrent changes to one group, inserts included, happen one
 * after the other. Rows this moves are updated directly: their `version` and `updated_at` don't
 * change, and records already loaded keep their old position until reloaded.
 *
 * The column is a nullable integer: Migration::positionColumn() and, to catch any duplicate the
 * code misses, addPositionConstraint(). Group columns should be NOT NULL: a unique constraint
 * never treats two NULLs as equal.
 *
 * @extends Behavior<ActiveRecord>
 *
 * @property ActiveRecord $owner the record whose position this keeps
 * @property-read int|null $currentPosition the record's position, null when it has none
 * @property-read int $countGroupRecords the positioned rows of the record's group, the record included (one query)
 * @property-read bool $isFirst whether the row is the first of its group
 * @property-read bool $isLast whether the row is the last of its group (one query)
 */
final class PositionBehavior extends Behavior
{
    /** The name models attach the behavior with. */
    public const string NAME = 'position';

    /** The largest value a PostgreSQL integer holds: a requested position is clamped to it before saving. */
    private const int MAX = 2_147_483_647;

    /** The integer column that stores the row's place in its group. */
    public string $positionAttribute = 'position';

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

    // Moves

    /**
     * Moves the row to the start of its group; the rows before it move down one.
     *
     * @return bool whether the row moved (false when it was already first)
     * @throws Exception
     */
    public function moveFirst(): bool
    {
        return $this->moveTo(1);
    }

    /**
     * Moves the row to $position in its group (below 1 means first, past the end means last),
     * shifting the rows in between by one.
     *
     * The move is a save of the position alone, so afterUpdate() shifts the other rows in the
     * same transaction, under the group's lock. A new row has no place to move from yet.
     *
     * @return bool whether the row moved
     * @throws Exception
     */
    public function moveTo(int $position): bool
    {
        if ($this->owner->isNewRecord) {
            return false;
        }
        $before = $this->currentPosition;
        $this->owner->setAttribute($this->positionAttribute, max(1, $position));
        if (!$this->owner->save(false, [$this->positionAttribute])) {
            return false;
        }

        // afterUpdate() leaves the position it settled on in the record.
        return $this->currentPosition !== $before;
    }

    /**
     * The record's position as an integer, whatever type the attribute holds (a numeric string
     * from a request, an int from the database).
     *
     * During a save it is the position asked for; afterInsert() and afterUpdate() then store the
     * real one.
     *
     * @return int|null null when the record has no position (not placed yet, or soft-deleted)
     */
    public function getCurrentPosition(): ?int
    {
        $value = $this->owner->getAttribute($this->positionAttribute);

        return is_numeric($value) ? (int) $value : null;
    }

    // Neighbours

    /**
     * Moves the row to the end of its group; the rows after it move up one.
     *
     * @return bool whether the row moved (false when it was already last)
     * @throws Exception
     */
    public function moveLast(): bool
    {
        return $this->moveTo($this->countGroupRecords);
    }

    /**
     * Moves the row one place towards the start of its group, swapping it with the previous row.
     *
     * @return bool whether the row moved (false when it was already first)
     * @throws Exception
     */
    public function movePrevious(): bool
    {
        return $this->moveTo(($this->currentPosition ?? 0) - 1);
    }

    /**
     * Moves the row one place towards the end of its group, swapping it with the next row.
     *
     * @return bool whether the row moved (false when it was already last)
     * @throws Exception
     */
    public function moveNext(): bool
    {
        return $this->moveTo(($this->currentPosition ?? 0) + 1);
    }

    /**
     * Whether the row is the last of its group. Runs a query each time.
     */
    public function getIsLast(): bool
    {
        $position = $this->currentPosition;

        return $position !== null && $position >= $this->countGroupRecords;
    }

    /**
     * Finds the number of positioned rows in the record's group, the record included, after
     * yii2tech's countGroupRecords(). Runs a query each time.
     *
     * During a save the record's own row still holds the position asked for (null, or past the
     * end), so the other rows are counted and the record added unless it's out of the order: not
     * saved yet, or soft-deleted.
     */
    public function getCountGroupRecords(): int
    {
        $query = $this->owner::find()
            ->andWhere($this->group())
            ->andWhere(['not', [$this->positionAttribute => null]]);
        if ($this->owner->isNewRecord) {
            // No key yet, so nothing to leave out: `id <> NULL` would match no row at all.
            return (int) $query->count();
        }
        $others = (int) $query->andWhere($this->notThisRow())->count();

        return $this->ownerIsSoftDeleted() ? $others : $others + 1;
    }

    /**
     * The record's group as it is now.
     *
     * @return array<string, mixed>
     */
    private function group(): array
    {
        return $this->groupOf($this->owner->getAttributes($this->groupAttributes));
    }

    // Event handlers

    /**
     * The group condition for these attribute values, sorted so the same group always gives the
     * same lock key.
     *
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
        $condition = ['or'];
        foreach ($this->owner->getPrimaryKey(true) as $column => $value) {
            $condition[] = ['<>', $column, $value];
        }

        return $condition;
    }

    /**
     * The row just before this one in its group.
     *
     * @return ActiveRecord|null null when this row is first or has no position
     */
    public function findPrevious(): ?ActiveRecord
    {
        $position = $this->currentPosition;

        return $position !== null && $position > 1 ? $this->findAt($position - 1) : null;
    }

    /**
     * The row at $position in the record's group.
     */
    private function findAt(int $position): ?ActiveRecord
    {
        $row = $this->owner::find()
            ->andWhere($this->group())
            ->andWhere([$this->positionAttribute => $position])
            ->one();

        return $row instanceof ActiveRecord ? $row : null;
    }

    /**
     * The row just after this one in its group.
     *
     * @return ActiveRecord|null null when this row is last or has no position
     */
    public function findNext(): ?ActiveRecord
    {
        $position = $this->currentPosition;

        return $position !== null && $position > 0 ? $this->findAt($position + 1) : null;
    }

    /**
     * The first row of this row's group: the record itself when it's first.
     *
     * @return ActiveRecord|null null when the group has no positioned row
     */
    public function findFirst(): ?ActiveRecord
    {
        return $this->isFirst ? $this->owner : $this->findAt(1);
    }

    // Internals

    /**
     * Whether the row is the first of its group, from its loaded position (no query).
     */
    public function getIsFirst(): bool
    {
        return $this->currentPosition === 1;
    }

    /**
     * The last row of this row's group.
     *
     * @return ActiveRecord|null null when the group has no positioned row
     */
    public function findLast(): ?ActiveRecord
    {
        $row = $this->owner::find()
            ->andWhere($this->group())
            ->andWhere(['not', [$this->positionAttribute => null]])
            ->orderBy([$this->positionAttribute => SORT_DESC])
            ->limit(1)
            ->one();

        return $row instanceof ActiveRecord ? $row : null;
    }

    /**
     * Keeps the requested position within the column's range; the real one is set after the save.
     * Below 1 means no particular place for a new row (it goes last) and the first place for an
     * existing one. A null position is left alone: a soft-deleted row keeps having none.
     */
    public function beforeSave(): void
    {
        $requested = $this->currentPosition;
        if ($requested === null) {
            return;
        }
        if ($requested < 1) {
            $this->owner->setAttribute($this->positionAttribute, $this->owner->isNewRecord ? null : 1);
        } elseif ($requested > self::MAX) {
            $this->owner->setAttribute($this->positionAttribute, self::MAX);
        }
    }

    /**
     * Puts the new row where it asked, or last, moving the rows from there on down one.
     * @throws JsonException|Exception
     */
    public function afterInsert(AfterSaveEvent $event): void
    {
        $group = $this->group();
        $this->lock([$group]);
        $this->place($group, $this->currentPosition);
    }

    /**
     * Serializes changes to these groups until the transaction ends. The keys are taken in a
     * fixed order, so two moves between the same groups can't deadlock.
     *
     * @param list<array<string, mixed>> $groups
     * @throws JsonException|Exception
     */
    private function lock(array $groups): void
    {
        $keys = [];
        foreach ($groups as $group) {
            $keys[] = $this->owner::tableName() . ':' . json_encode($group, JSON_THROW_ON_ERROR);
        }
        $keys = array_values(array_unique($keys));
        sort($keys);
        $db = $this->owner::getDb();
        if ($db->getTransaction() === null) {
            throw new InvalidCallException(sprintf('%s changes positions only inside a transaction: return OP_ALL from %s::transactions().', self::class, $this->owner::class));
        }
        foreach ($keys as $key) {
            $db->createCommand('SELECT pg_advisory_xact_lock(hashtextextended(:key, 0))', [':key' => $key])->execute();
        }
    }

    /**
     * Puts the row, already saved in $group, at $requested (last when null or past the end),
     * moving the rows from there on down one.
     *
     * @param array<string, mixed> $group
     */
    private function place(array $group, ?int $requested): void
    {
        $count = $this->countGroupRecords;
        $target = $requested === null || $requested < 1 || $requested > $count ? $count : $requested;
        if ($target < $count) {
            $this->shift($group, ['>=', $this->positionAttribute, $target], 1);
        }
        $this->write($target);
    }

    /**
     * Moves the other rows of $group that match $condition by $by places, in one statement.
     *
     * @param array<string, mixed> $group
     * @param array<int, mixed> $condition
     */
    private function shift(array $group, array $condition, int $by): void
    {
        $this->owner::updateAll(
            [$this->positionAttribute => new Expression($this->owner::getDb()->quoteColumnName($this->positionAttribute) . ($by > 0 ? ' + ' : ' - ') . abs($by))],
            ['and', $group, $condition, $this->notThisRow()],
        );
    }

    /**
     * Stores the final position, skipping the query when the row already has it.
     */
    private function write(?int $position): void
    {
        if ($this->owner->getAttribute($this->positionAttribute) !== $position || $this->owner->getOldAttribute($this->positionAttribute) !== $position) {
            $this->owner->updateAttributes([$this->positionAttribute => $position]);
        }
    }

    /**
     * Applies a changed position or group: moves the row and shifts the rows it passes over, or
     * closes its gap in the old group and places it in the new one.
     *
     * @throws JsonException|Exception
     */
    public function afterUpdate(AfterSaveEvent $event): void
    {
        if ($this->ownerIsSoftDeleted()) {
            return;
        }
        $changed = $event->changedAttributes;
        $groupChanged = array_intersect_key($changed, array_flip($this->groupAttributes)) !== [];
        if (!$groupChanged && !array_key_exists($this->positionAttribute, $changed)) {
            return;
        }

        $old = $this->oldValue($changed);
        $newGroup = $this->group();
        if ($groupChanged) {
            $oldValues = $this->owner->getAttributes($this->groupAttributes);
            foreach ($this->groupAttributes as $attribute) {
                if (array_key_exists($attribute, $changed)) {
                    $oldValues[$attribute] = $changed[$attribute];
                }
            }
            $oldGroup = $this->groupOf($oldValues);
            $this->lock([$oldGroup, $newGroup]);
            if ($old !== null) {
                $this->shift($oldGroup, ['>', $this->positionAttribute, $old], -1);
            }
            // Last in the new group, unless the same save asked for a position.
            $this->place($newGroup, array_key_exists($this->positionAttribute, $changed) ? $this->currentPosition : null);

            return;
        }

        $this->lock([$newGroup]);
        if ($old === null) {
            $this->place($newGroup, $this->currentPosition);

            return;
        }
        // Counted under the lock, so a concurrent insert can't make the target stale.
        $target = min(max(1, $this->currentPosition ?? $old), $this->countGroupRecords);
        if ($target < $old) {
            // Moving up: the rows from the target up to the old place move down one.
            $this->shift($newGroup, ['and', ['>=', $this->positionAttribute, $target], ['<', $this->positionAttribute, $old]], 1);
        } elseif ($target > $old) {
            // Moving down: the rows after the old place up to the target move up one.
            $this->shift($newGroup, ['and', ['>', $this->positionAttribute, $old], ['<=', $this->positionAttribute, $target]], -1);
        }
        $this->write($target);
    }

    /**
     * The position before the save: from the changed attributes when it changed.
     *
     * @param array<string, mixed> $changed
     */
    private function oldValue(array $changed): ?int
    {
        if (!array_key_exists($this->positionAttribute, $changed)) {
            return $this->currentPosition;
        }
        $value = $changed[$this->positionAttribute];

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * Closes the gap like a delete, then takes the row out of the order.
     *
     * @throws JsonException|Exception
     */
    public function afterSoftDelete(): void
    {
        $this->afterDelete();
        $this->write(null);
    }

    /**
     * Moves the rows after the deleted one up one.
     *
     * @throws JsonException|Exception
     */
    public function afterDelete(): void
    {
        $position = $this->currentPosition;
        if ($position !== null && $position > 0) {
            $group = $this->group();
            $this->lock([$group]);
            $this->shift($group, ['>', $this->positionAttribute, $position], -1);
        }
    }

    /**
     * Whether the owner is soft-deleted (it has a SoftDeleteBehavior); a record without one never is.
     */
    private function ownerIsSoftDeleted(): bool
    {
        $softDelete = $this->owner->getBehavior(SoftDeleteBehavior::NAME);

        return $softDelete instanceof SoftDeleteBehavior && $softDelete->isDeleted();
    }

    /**
     * Puts the restored row back at the end of its group.
     *
     * @throws JsonException|Exception
     */
    public function afterRestore(): void
    {
        $group = $this->group();
        $this->lock([$group]);
        $this->place($group, null);
    }
}
