<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\behaviors\AuditLogBehavior;
use app\core\db\ActiveRecord;

/**
 * A model whose table has none of the optional core columns.
 *
 * @property int $id
 * @property int|null $item_id
 * @property string $label
 */
final class TestTag extends ActiveRecord
{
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

    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        unset($behaviors[AuditLogBehavior::NAME]);

        return $behaviors;
    }
}
