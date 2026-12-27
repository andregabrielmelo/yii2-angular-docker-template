<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\ActiveRecord;

/**
 * A test_item's one detail (a hasOne it owns).
 *
 * @property int $id
 * @property int $item_id
 * @property string $body
 */
final class TestDetail extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%test_detail}}';
    }

    public function rules(): array
    {
        return [[['body'], 'required'], [['body'], 'string', 'max' => 20], [['item_id'], 'integer']];
    }

    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        // The table has none of the bookkeeping columns, and isn't audited.
        unset($behaviors['timestamp'], $behaviors['blameable'], $behaviors[SoftDeleteBehavior::NAME], $behaviors[AuditLogBehavior::NAME]);

        return $behaviors;
    }
}
