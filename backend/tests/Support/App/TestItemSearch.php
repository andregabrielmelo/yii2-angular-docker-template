<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\base\SearchModel;
use Override;
use yii\db\ActiveQuery;

/**
 * The test items list: `q` searches the name, ignoring case; `active` filters. The tags
 * (`?expand=tags`) are loaded with the page.
 *
 * @extends SearchModel<TestItem>
 */
final class TestItemSearch extends SearchModel
{
    public mixed $active = null;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            [['active'], 'boolean'],
        ];
    }

    #[Override]
    protected function query(): ActiveQuery
    {
        $testItemTableName = TestItem::tableName();
        $query = TestItem::find()->with('tags');
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere($this->textMatches("$testItemTableName.name"));
        }
        $query->andFilterWhere(["$testItemTableName.active" => $this->active === null || $this->active === '' ? null : (bool) $this->active]);

        return $query;
    }
}
