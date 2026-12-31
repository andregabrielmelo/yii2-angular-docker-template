<?php

declare(strict_types=1);

namespace app\core\behaviors;

use yii\base\Behavior;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\db\ActiveQuery;
use yii\db\ActiveRecord;

/**
 * The scopes of a model with SoftDeleteBehavior, on its query class:
 *
 * ```php
 * public function behaviors(): array
 * {
 *     return [SoftDeleteQueryBehavior::NAME => SoftDeleteQueryBehavior::class];
 * }
 *
 * Project::find()->all();              // every row, as Yii's find()
 * Project::find()->notDeleted()->all(); // rows that aren't deleted
 * Project::find()->deleted()->all();    // only deleted rows
 * ```
 *
 * The conditions come from the model's SoftDeleteBehavior: a kept row holds every restore value
 * (`deleted_at IS NULL`), a deleted one doesn't (`NOT (deleted_at IS NULL)`), which holds for a
 * time as well as a flag. Columns are qualified with the query's alias when the scope is added:
 * call alias() before it. On a relation, add the scope in its callback:
 * `->joinWith(['project' => fn(ProjectQuery $q) => $q->notDeleted()])`.
 *
 * @extends Behavior<ActiveQuery<ActiveRecord>>
 */
final class SoftDeleteQueryBehavior extends Behavior
{
    /** The name query classes attach the behavior with. */
    public const string NAME = 'softDelete';

    /**
     * Only rows that are not deleted.
     *
     * @return ActiveQuery<ActiveRecord>
     *
     * @throws InvalidConfigException when the model has no SoftDeleteBehavior
     */
    public function notDeleted(): ActiveQuery
    {
        return $this->query()->andWhere($this->notDeletedCondition());
    }

    /**
     * Only deleted rows.
     *
     * @return ActiveQuery<ActiveRecord>
     *
     * @throws InvalidConfigException when the model has no SoftDeleteBehavior
     */
    public function deleted(): ActiveQuery
    {
        return $this->query()->andWhere(['not', $this->notDeletedCondition()]);
    }

    /**
     * `[alias.attribute => restore value]` for each attribute the model's behavior sets.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidConfigException
     */
    private function notDeletedCondition(): array
    {
        $query = $this->query();
        $alias = array_key_first($query->getTablesUsedInFrom());

        $condition = [];
        foreach ($this->modelBehavior($query)->restoreAttributeValues as $attribute => $value) {
            $condition["$alias.$attribute"] = $value;
        }

        return $condition;
    }

    /**
     * @param ActiveQuery<ActiveRecord> $query
     *
     * @throws InvalidConfigException
     */
    private function modelBehavior(ActiveQuery $query): SoftDeleteBehavior
    {
        /** @var class-string<ActiveRecord> $modelClass */
        $modelClass = $query->modelClass;
        foreach ($modelClass::instance()->getBehaviors() as $behavior) {
            if ($behavior instanceof SoftDeleteBehavior) {
                return $behavior;
            }
        }

        throw new InvalidConfigException("$modelClass has no " . SoftDeleteBehavior::class . '.');
    }

    /**
     * @return ActiveQuery<ActiveRecord>
     */
    private function query(): ActiveQuery
    {
        return $this->owner ?? throw new InvalidCallException(self::class . ' is not attached to a query.');
    }
}
