<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\db\ActiveRecord;
use Override;

/**
 * A test_item's one detail (a hasOne it owns).
 *
 * @property int $id
 * @property int $item_id
 * @property string $body
 */
final class TestDetail extends ActiveRecord
{
    #[Override]
    protected static bool $audited = false;

    public static function tableName(): string
    {
        return '{{%test_detail}}';
    }

    public function rules(): array
    {
        return [[['body'], 'required'], [['body'], 'string', 'max' => 20], [['item_id'], 'integer']];
    }
}
