<?php

declare(strict_types=1);

namespace app\core\db;

use InvalidArgumentException;
use Override;
use yii\db\ActiveQuery as YiiActiveQuery;

/**
 * The query every core ActiveRecord returns from find(). find() returns every row, soft-deleted
 * or not, as Yii's does; the soft-delete scopes are opt-in:
 *
 * ```php
 * Project::find()->all();               // every row
 * Project::find()->notDeleted()->all(); // rows that aren't deleted
 * Project::find()->deleted()->all();    // only deleted rows
 * ```
 *
 * The conditions come from the model (ActiveRecord::notDeletedCondition() and
 * deletedCondition()), qualified with the query's alias when the scope is added: call alias()
 * before the scope. ActiveController and SearchModel add notDeleted(), so the REST endpoints never
 * show a soft-deleted row.
 *
 * @template T of ActiveRecord|array = ActiveRecord|array<array-key, mixed>
 * @extends YiiActiveQuery<T>
 */
class ActiveQuery extends YiiActiveQuery
{
    /**
     * Fails fast when the model isn't a core ActiveRecord: the scopes need its conditions.
     */
    #[Override]
    public function init(): void
    {
        parent::init();
        $this->recordClass();
    }

    /**
     * Only rows that are not soft-deleted; every row when the model has no soft delete.
     *
     * @return $this
     */
    public function notDeleted(): static
    {
        $condition = $this->recordClass()::notDeletedCondition($this->tableAlias());

        return $condition === null ? $this : $this->andWhere($condition);
    }

    /**
     * Only soft-deleted rows; none when the model has no soft delete.
     *
     * @return $this
     */
    public function deleted(): static
    {
        return $this->andWhere($this->recordClass()::deletedCondition($this->tableAlias()) ?? '1 = 0');
    }

    /**
     * @return class-string<ActiveRecord>
     */
    private function recordClass(): string
    {
        $modelClass = $this->modelClass;
        if (!is_a($modelClass, ActiveRecord::class, true)) {
            throw new InvalidArgumentException('The $modelClass must be a subclass of ' . ActiveRecord::class . '.');
        }

        return $modelClass;
    }

    private function tableAlias(): string
    {
        [, $alias] = $this->getTableNameAndAlias();

        return $alias;
    }
}
