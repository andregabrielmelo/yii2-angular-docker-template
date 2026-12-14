<?php

declare(strict_types=1);

namespace tests\Support\App;

use common\core\db\ActiveRecord;
use Override;

/**
 * A model whose table has none of the optional core columns.
 *
 * @property int $id
 * @property int|null $item_id
 * @property string $label
 */
final class TestTag extends ActiveRecord
{
    #[Override]
    protected static bool $audited = false;

    public static function tableName(): string
    {
        return '{{%test_tag}}';
    }

    public function rules(): array
    {
        return [
            [['label'], 'required'],
            [['item_id'], 'integer'],
        ];
    }
}
