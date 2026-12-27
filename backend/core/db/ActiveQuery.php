<?php

declare(strict_types=1);

namespace app\core\db;

use app\core\behaviors\SoftDeleteBehavior;
use yii\db\ActiveQuery as YiiActiveQuery;

/**
 * The query every core ActiveRecord returns from find(), with the soft-delete scopes. Rows are
 * not filtered by default: callers say what they want, and the REST layer asks for notDeleted().
 * The scopes match whatever the model's SoftDeleteBehavior is configured with (`deleted_at`, a
 * flag, a status). On a model without soft delete, notDeleted() leaves the query unchanged and
 * onlyDeleted() matches nothing.
 *
 * A subclass rather than a query behavior: the scopes stay visible to PHPStan and the IDE, and
 * they need the protected getTableNameAndAlias().
 *
 * @template T of ActiveRecord|array = ActiveRecord|array<array-key, mixed>
 * @extends YiiActiveQuery<T>
 */
class ActiveQuery extends YiiActiveQuery
{
    /**
     * notDeleted() for false, onlyDeleted() for true, every row for null: a filter that comes
     * from a request (SearchModel's `deleted`).
     *
     * @return $this
     */
    public function filterDeleted(?bool $deleted): static
    {
        return match ($deleted) {
            false => $this->notDeleted(),
            true => $this->onlyDeleted(),
            null => $this,
        };
    }

    /**
     * Only rows that are not soft-deleted.
     *
     * @return $this
     */
    public function notDeleted(): static
    {
        $behavior = $this->softDeleteBehavior();

        return $behavior instanceof SoftDeleteBehavior ? $this->andWhere($behavior->notDeletedCondition($this->tableAlias())) : $this;
    }

    /**
     * The model's soft-delete behavior, read from its shared instance (Model::instance()): the
     * configuration is per class, so one instance serves every query.
     */
    private function softDeleteBehavior(): ?SoftDeleteBehavior
    {
        $modelClass = $this->modelClass;
        if (!is_a($modelClass, ActiveRecord::class, true)) {
            return null;
        }

        return $modelClass::instance()->getSoftDeleteBehavior();
    }

    /**
     * The query's alias, or its table, so the condition stays unambiguous in joins.
     */
    private function tableAlias(): string
    {
        [, $alias] = $this->getTableNameAndAlias();

        return $alias;
    }

    /**
     * Only soft-deleted rows (none, on a model without soft delete).
     *
     * @return $this
     */
    public function onlyDeleted(): static
    {
        $behavior = $this->softDeleteBehavior();

        return $this->andWhere($behavior?->deletedCondition($this->tableAlias()) ?? '1 = 0');
    }
}
