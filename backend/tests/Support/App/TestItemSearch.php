<?php

declare(strict_types=1);

namespace tests\Support\App;

use common\core\base\SearchModel;
use common\core\db\ActiveQuery;

/**
 * @extends SearchModel<TestItem>
 */
final class TestItemSearch extends SearchModel
{
    public mixed $active = null;

    public function modelClass(): string
    {
        return TestItem::class;
    }

    public function rules(): array
    {
        return [...parent::rules(), [['active'], 'boolean']];
    }

    protected function applySearch(ActiveQuery $query, string $term): void
    {
        $query->andWhere($this->unaccentLike(['name'], $term));
    }

    protected function applyFilters(ActiveQuery $query): void
    {
        $query->andFilterWhere(['active' => $this->active === null || $this->active === '' ? null : (bool) $this->active]);
    }
}
