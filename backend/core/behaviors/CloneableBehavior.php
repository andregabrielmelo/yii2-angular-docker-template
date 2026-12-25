<?php

declare(strict_types=1);

namespace app\core\behaviors;

use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use app\core\exceptions\ValidationException;
use yii\base\Behavior;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\base\Model;
use yii\db\ActiveQuery as YiiActiveQuery;

/**
 * Copies a record, and the records it owns, in one transaction:
 * `$copy = $project->cloneRecord(['name' => 'Project (copy)'])`.
 *
 * - Copied: every column except the primary key, the columns the base ActiveRecord fills
 *   (timestamps, blame, `deleted_at`, `version`), a PositionBehavior's attribute (so the copy goes
 *   last in its group) and $except.
 * - $relations: hasOne or hasMany relations whose records belong to this one: their foreign key
 *   points at this record's primary key, with no via(). Each related record is copied and
 *   pointed at the copy. One with its own CloneableBehavior is copied with its own $except and
 *   $relations, so nested records follow. Soft-deleted related records stay behind. Records with
 *   a PositionBehavior are copied in position order, so the copies keep their order.
 * - Validation: the copy and every related copy are validated. The first one that fails rolls
 *   everything back and throws ValidationException (a 422). A related record's errors are under
 *   `<relation>.<index>.<attribute>` (`<relation>.<attribute>` for a hasOne).
 * - Events: EVENT_BEFORE_CLONE before the copy is saved (setting CloneEvent::$isValid to false
 *   cancels the clone: cloneRecord() returns null), EVENT_AFTER_CLONE once the copy and its
 *   related copies are saved. Both run inside the transaction and are raised on the source.
 *
 * @extends Behavior<ActiveRecord>
 */
final class CloneableBehavior extends Behavior
{
    public const string EVENT_BEFORE_CLONE = 'beforeClone';
    public const string EVENT_AFTER_CLONE = 'afterClone';

    /** @var list<string> Columns not to copy, besides the ones above (a unique code, a counter...). */
    public array $except = [];

    /** @var list<string> Relations whose records are copied with this one. */
    public array $relations = [];

    /**
     * @param array<string, mixed> $attributes set on the copy after copying, as safe attributes of $scenario
     *
     * @return ActiveRecord|null the saved copy, or null when an EVENT_BEFORE_CLONE handler cancelled it
     *
     * @throws ValidationException when the copy or a related copy is invalid; nothing is saved
     */
    public function cloneRecord(array $attributes = [], string $scenario = Model::SCENARIO_DEFAULT): ?ActiveRecord
    {
        $source = $this->record();
        $this->checkRelations($source);

        /** @var ActiveRecord|null */
        return $source::getDb()->transaction(function () use ($source, $attributes, $scenario): ?ActiveRecord {
            $copy = self::copyOf($source, $this->except, $scenario);
            $copy->setAttributes($attributes);

            $event = new CloneEvent(['source' => $source, 'copy' => $copy]);
            $source->trigger(self::EVENT_BEFORE_CLONE, $event);
            if (!$event->isValid) {
                return null;
            }
            if (!$copy->save()) {
                throw ValidationException::fromModel($copy);
            }
            $this->copyRelated($source, $copy, '');
            $source->trigger(self::EVENT_AFTER_CLONE, new CloneEvent(['source' => $source, 'copy' => $copy]));

            return $copy;
        });
    }

    /**
     * Copies $source's related records (and theirs, through their own behavior) onto $copy.
     *
     * @throws ValidationException
     */
    private function copyRelated(ActiveRecord $source, ActiveRecord $copy, string $prefix): void
    {
        foreach ($this->relations as $name) {
            $query = $this->ownedRelation($source, $name);
            $childClass = $query->modelClass;
            if (is_a($childClass, ActiveRecord::class, true) && $query instanceof ActiveQuery) {
                $query->notDeleted();
                $position = self::positionAttribute(new $childClass());
                if ($position !== null) {
                    $query->orderBy([$position => SORT_ASC]);
                }
            }
            $children = $query->multiple ? $query->all() : array_filter([$query->one()]);

            foreach (array_values($children) as $index => $child) {
                $path = $prefix . $name . ($query->multiple ? '.' . $index : '') . '.';
                $behavior = self::behaviorOf($child);
                $childCopy = self::copyOf($child, $behavior instanceof self ? $behavior->except : [], Model::SCENARIO_DEFAULT);
                foreach ($query->link as $foreignKey => $primaryKey) {
                    $childCopy->setAttribute($foreignKey, $copy->getAttribute($primaryKey));
                }
                if (!$childCopy->save()) {
                    $errors = [];
                    foreach (ValidationException::errorsOf($childCopy) as $attribute => $messages) {
                        $errors[$path . $attribute] = $messages;
                    }
                    throw new ValidationException($errors);
                }
                if ($behavior instanceof self) {
                    $behavior->checkRelations($child);
                    $behavior->copyRelated($child, $childCopy, $path);
                }
            }
        }
    }

    /**
     * Fails early, before anything is written, on a relation that isn't one this record owns.
     */
    private function checkRelations(ActiveRecord $source): void
    {
        foreach ($this->relations as $name) {
            $this->ownedRelation($source, $name);
        }
    }

    /**
     * @return YiiActiveQuery<ActiveRecord>
     */
    private function ownedRelation(ActiveRecord $source, string $name): YiiActiveQuery
    {
        $query = $source->getRelation($name, false);
        if (!$query instanceof YiiActiveQuery) {
            throw new InvalidConfigException($source::class . " has no relation {$name} to clone.");
        }
        $primaryKey = $source::primaryKey();
        $pointsHere = $query->link !== [] && array_diff(array_values($query->link), $primaryKey) === [];
        if ($query->via !== null || !$pointsHere) {
            throw new InvalidConfigException(
                $source::class . "::{$name} can't be cloned: its records must point at this record's primary key, without via().",
            );
        }

        return $query;
    }

    /**
     * A new record of $record's class with its copyable attributes.
     *
     * @param list<string> $except
     */
    private static function copyOf(ActiveRecord $record, array $except, string $scenario): ActiveRecord
    {
        $class = $record::class;
        $copy = new $class();
        $copy->setScenario($scenario);

        $skip = [
            ...$record::primaryKey(),
            ActiveRecord::CREATED_AT,
            ActiveRecord::UPDATED_AT,
            ActiveRecord::CREATED_BY,
            ActiveRecord::UPDATED_BY,
            ActiveRecord::DELETED_AT,
            ActiveRecord::VERSION,
            ...$except,
        ];
        $position = self::positionAttribute($record);
        if ($position !== null) {
            $skip[] = $position;
        }
        $copy->setAttributes(array_diff_key($record->getAttributes(), array_flip($skip)), false);

        return $copy;
    }

    private static function positionAttribute(ActiveRecord $record): ?string
    {
        foreach ($record->getBehaviors() as $behavior) {
            if ($behavior instanceof PositionBehavior) {
                return $behavior->attribute;
            }
        }

        return null;
    }

    private static function behaviorOf(ActiveRecord $record): ?self
    {
        foreach ($record->getBehaviors() as $behavior) {
            if ($behavior instanceof self) {
                return $behavior;
            }
        }

        return null;
    }

    private function record(): ActiveRecord
    {
        return $this->owner ?? throw new InvalidCallException(self::class . ' is not attached to a record.');
    }
}
