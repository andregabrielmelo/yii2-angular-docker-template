<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\ActiveRecord;

/**
 * A note on a test_step (owned by the step, two levels below the item).
 *
 * @property int $id
 * @property int $step_id
 * @property string $body
 */
final class TestNote extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%test_note}}';
    }

    public function rules(): array
    {
        return [[['body'], 'required'], [['body'], 'string', 'max' => 20], [['step_id'], 'integer']];
    }

    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        // The table has none of the bookkeeping columns, and isn't audited.
        unset($behaviors['timestamp'], $behaviors['blameable'], $behaviors[SoftDeleteBehavior::NAME], $behaviors[AuditLogBehavior::NAME]);

        return $behaviors;
    }
}
