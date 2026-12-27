<?php

declare(strict_types=1);

namespace app\core\behaviors;

use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use app\core\exceptions\ValidationException;
use Throwable;
use yii\base\Behavior;
use yii\base\Event;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\base\Model;
use yii\base\ModelEvent;
use yii\db\Exception;

/**
 * Copies a record, and the records it owns, in one transaction:
 * `$copy = $project->cloneActiveRecord(['name' => 'Project (copy)'])`.
 *
 * - Copied: $fields (every column when empty), except the primary key and the columns the base
 *   record fills (timestamps, blame, `deleted_at`, `version`), which start afresh, and a
 *   PositionBehavior's column, so the copy goes last in its group. Soft-deleted related records
 *   aren't copied.
 * - $relations: hasOne or hasMany relations whose records belong to this one: their foreign key
 *   points at this record's primary key, with no via(). Each related record is copied and
 *   pointed at the copy. One with its own CloneableBehavior is copied with its own $fields and
 *   $relations, so nested records follow; one without gets every column.
 * - Events: EVENT_BEFORE_CLONE (a ModelEvent) before the copy is saved (setting $isValid to false
 *   cancels the clone: cloneActiveRecord() returns null), EVENT_AFTER_CLONE once the copy and its
 *   related copies are saved. Both run inside the transaction and are raised on the source (the
 *   event's sender).
 *
 * @extends Behavior<ActiveRecord>
 */
final class CloneableBehavior extends Behavior
{
    public const string EVENT_BEFORE_CLONE = 'beforeClone';
    public const string EVENT_AFTER_CLONE = 'afterClone';

    /** @var list<string> Columns to copy; empty copies every column but the ones above. */
    public array $fields = [];

    /** @var list<string> Relations whose records are copied with this one. */
    public array $relations = [];

    /**
     * @param array<string, mixed> $attributes set on the copy after copying, as safe attributes of $scenario
     *
     * @return ActiveRecord|null the saved copy, or null when an EVENT_BEFORE_CLONE handler cancelled it
     *
     * @throws ValidationException when the copy or a related copy is invalid; nothing is saved
     * @throws InvalidConfigException when $relations names a relation this record doesn't own
     * @throws Throwable
     */
    public function cloneActiveRecord(array $attributes = [], string $scenario = Model::SCENARIO_DEFAULT): ?ActiveRecord
    {
        $source = $this->owner ?? throw new InvalidCallException(self::class . ' is not attached to a record.');

        /** @var ActiveRecord|null */
        return $source::getDb()->transaction(function () use ($source, $attributes, $scenario): ?ActiveRecord {
            $copy = $this->clone($source);
            $copy->setScenario($scenario);
            $copy->setAttributes($attributes);

            $event = new ModelEvent();
            $source->trigger(self::EVENT_BEFORE_CLONE, $event);
            if (!$event->isValid) {
                return null;
            }

            if (!$copy->save()) {
                throw new ValidationException($copy->errors);
            }

            $this->cloneRelations($source, $copy, '');
            $source->trigger(self::EVENT_AFTER_CLONE, new Event());

            return $copy;
        });
    }

    /**
     * A new record of $record's class with the columns this behavior copies.
     */
    private function clone(ActiveRecord $record): ActiveRecord
    {
        $class = $record::class;
        $copy = new $class();
        $skipped = [
            ...$record::primaryKey(),
            ActiveRecord::CREATED_AT,
            ActiveRecord::UPDATED_AT,
            ActiveRecord::CREATED_BY,
            ActiveRecord::UPDATED_BY,
            ActiveRecord::DELETED_AT,
            ActiveRecord::VERSION,
        ];
        // A positioned copy goes last in its group, like a new record that asks for no place.
        foreach ($record->getBehaviors() as $behavior) {
            if ($behavior instanceof PositionBehavior) {
                $skipped[] = $behavior->positionAttribute;
            }
        }
        $copy->setAttributes($record->getAttributes($this->fields === [] ? null : $this->fields, $skipped), false);

        return $copy;
    }

    /**
     * Copies $source's related records onto $copy, and theirs through their own behavior.
     * $prefix is where $source's errors go (`steps.1.`), so a nested error says which record failed.
     *
     * @throws ValidationException
     * @throws InvalidConfigException
     * @throws Exception
     */
    private function cloneRelations(ActiveRecord $source, ActiveRecord $copy, string $prefix): void
    {
        foreach ($this->relations as $name) {
            $query = $source->getRelation($name);
            if (!$query instanceof ActiveQuery || $query->via !== null || array_values($query->link) !== $source::primaryKey()) {
                throw new InvalidConfigException(
                    $source::class . "::$name can't be cloned: its records must point at this record's primary key, without via().",
                );
            }
            // Soft-deleted records stay behind: the copy starts with what is visible.
            $query = (clone $query)->notDeleted();
            $records = $query->multiple ? $query->all() : [$query->one()];

            foreach (array_values($records) as $index => $record) {
                if (!$record instanceof ActiveRecord) { // a hasOne with no record
                    continue;
                }
                $path = $prefix . $name . ($query->multiple ? ".$index" : '') . '.';

                // A record without a CloneableBehavior of its own gets every column and no relations.
                $behavior = new self();
                foreach ($record->behaviors as $attached) {
                    if ($attached instanceof self) {
                        $behavior = $attached;
                        break;
                    }
                }

                $recordCopy = $behavior->clone($record);
                foreach ($query->link as $foreignKey => $primaryKey) {
                    $recordCopy->setAttribute($foreignKey, $copy->getAttribute($primaryKey));
                }
                if (!$recordCopy->save()) {
                    $errors = [];
                    foreach ($recordCopy->errors as $attribute => $messages) {
                        $errors[$path . $attribute] = $messages;
                    }
                    throw new ValidationException($errors);
                }
                $behavior->cloneRelations($record, $recordCopy, $path);
            }
        }
    }
}
