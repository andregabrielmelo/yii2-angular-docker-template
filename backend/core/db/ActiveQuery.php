<?php

declare(strict_types=1);

namespace app\core\db;

use Override;
use yii\db\ActiveQuery as YiiActiveQuery;
use yii\db\Query;
use yii\db\QueryBuilder;

/**
 * The query every core ActiveRecord returns from find(). It leaves soft-deleted rows out unless
 * told otherwise: withDeleted() keeps every row, onlyDeleted() only the deleted ones. The scope
 * matches whatever the model's SoftDeleteBehavior is configured with (`deleted_at`, a flag, a
 * status). On a model without soft delete, every row counts as not deleted.
 *
 * The scope is applied when the query is built, so it can still change after find(), and it
 * covers relations and findOne() too.
 *
 * @template T of ActiveRecord|array = ActiveRecord|array<array-key, mixed>
 * @extends YiiActiveQuery<T>
 */
class ActiveQuery extends YiiActiveQuery
{
    /** Which rows the soft-delete scope keeps: false not deleted, true only deleted, null all. */
    private ?bool $deleted = false;

    /**
     * Only rows that are not soft-deleted (the default).
     *
     * @return $this
     */
    public function notDeleted(): static
    {
        $this->deleted = false;

        return $this;
    }

    /**
     * Only soft-deleted rows (none, on a model without soft delete).
     *
     * @return $this
     */
    public function onlyDeleted(): static
    {
        $this->deleted = true;

        return $this;
    }

    /**
     * Every row, soft-deleted or not.
     *
     * @return $this
     */
    public function withDeleted(): static
    {
        $this->deleted = null;

        return $this;
    }

    /**
     * Adds the soft-delete condition, qualified with the query's alias so it stays unambiguous
     * when another soft-deletable table is joined. Once: a query run twice doesn't add it again.
     *
     * @param QueryBuilder $builder
     */
    #[Override]
    public function prepare($builder): Query
    {
        if ($this->deleted !== null) {
            $modelClass = $this->modelClass;
            $behavior = is_a($modelClass, ActiveRecord::class, true) ? $modelClass::instance()->softDeleteBehavior : null;
            [, $alias] = $this->getTableNameAndAlias();
            if ($this->deleted) {
                $this->andWhere($behavior?->deletedCondition($alias) ?? '1 = 0');
            } elseif ($behavior !== null) {
                $this->andWhere($behavior->notDeletedCondition($alias));
            }
            $this->deleted = null;
        }

        return parent::prepare($builder);
    }
}
