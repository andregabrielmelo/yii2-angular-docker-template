<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use Override;
use yii\data\ActiveDataProvider;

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

    #[Override]
    public function search(array $params): ActiveDataProvider
    {
        $dataProvider = parent::search($params);
        /** @var ActiveQuery<TestItem> $query parent::search() built it from TestItem::find() */
        $query = $dataProvider->query;
        $tableName = TestItem::tableName();

        $query->andFilterWhere(["$tableName.active" => $this->active === null || $this->active === '' ? null : (bool) $this->active]);

        return $dataProvider;
    }

    protected function searchColumns(): array
    {
        return ['name'];
    }
}
