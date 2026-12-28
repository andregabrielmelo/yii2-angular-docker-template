<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\behaviors\SoftDeleteBehavior;
use yii\db\ActiveRecord;

/**
 * A test_item as a plain Yii ActiveRecord with only SoftDeleteBehavior: it works without the core
 * ActiveRecord or any other behavior.
 *
 * @property int $id
 * @property string $name
 * @property string|null $deleted_at
 *
 * @mixin SoftDeleteBehavior
 */
final class TestPlainItem extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%test_item}}';
    }

    public function rules(): array
    {
        return [[['name'], 'required']];
    }

    public function behaviors(): array
    {
        return [
            SoftDeleteBehavior::NAME => [
                'class' => SoftDeleteBehavior::class,
                'softDeleteAttributeValues' => ['deleted_at' => static fn(): string => date('Y-m-d H:i:sP')],
                'restoreAttributeValues' => ['deleted_at' => null],
            ],
        ];
    }
}
