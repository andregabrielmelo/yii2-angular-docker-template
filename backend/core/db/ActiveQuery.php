<?php

declare(strict_types=1);

namespace app\core\db;

use yii\db\ActiveQuery as YiiActiveQuery;

/**
 * The query every core ActiveRecord returns from find(), with the soft-delete scopes. Rows are
 * not filtered by default: callers say what they want, and the REST layer asks for notDeleted().
 * On a model without soft delete both scopes leave the query unchanged / empty.
 *
 * @template T of ActiveRecord|array = ActiveRecord|array<array-key, mixed>
 * @extends YiiActiveQuery<T>
 */
class ActiveQuery extends YiiActiveQuery
{
    /**
     * Only rows that are not soft-deleted.
     *
     * @return $this
     */
    public function notDeleted(): static
    {
        $column = $this->deletedAtColumn();

        return $column === null ? $this : $this->andWhere([$column => null]);
    }

    /**
     * Only soft-deleted rows (none, on a model without soft delete).
     *
     * @return $this
     */
    public function onlyDeleted(): static
    {
        $column = $this->deletedAtColumn();

        return $column === null ? $this->andWhere('1 = 0') : $this->andWhere(['not', [$column => null]]);
    }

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
     * The deleted-at column, qualified with the query's alias so joins stay unambiguous.
     */
    private function deletedAtColumn(): ?string
    {
        $modelClass = $this->modelClass;
        if (!is_a($modelClass, ActiveRecord::class, true) || !$modelClass::hasColumn(ActiveRecord::DELETED_AT)) {
            return null;
        }
        [, $alias] = $this->getTableNameAndAlias();

        return $alias . '.' . ActiveRecord::DELETED_AT;
    }
}
