<?php

declare(strict_types=1);

namespace tests\Support\App;

use common\core\db\ActiveQuery;
use common\core\db\ActiveRecord;

/**
 * @property int $id
 * @property string $name
 * @property bool $active
 * @property string|null $secret_token
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property string|null $deleted_at
 * @property-read list<TestTag> $tags
 */
final class TestItem extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%test_item}}';
    }

    public function rules(): array
    {
        return [
            [['name'], 'required'],
            [['name'], 'string', 'max' => 100],
            [['active'], 'boolean'],
            [['secret_token'], 'string', 'max' => 100],
            [['version'], 'integer'],
        ];
    }

    public function fields(): array
    {
        $fields = parent::fields();
        unset($fields['secret_token']);

        return $fields;
    }

    /**
     * @return array<int, string>
     */
    public function extraFields(): array
    {
        return ['tags'];
    }

    /**
     * @return ActiveQuery<TestTag>
     */
    public function getTags(): ActiveQuery
    {
        /** @var ActiveQuery<TestTag> */
        return $this->hasMany(TestTag::class, ['item_id' => 'id']);
    }
}
