<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\db\ActiveRecord;
use Override;

/**
 * A note on a test_step (owned by the step, two levels below the item).
 *
 * @property int $id
 * @property int $step_id
 * @property string $body
 */
final class TestNote extends ActiveRecord
{
    #[Override]
    protected static bool $audited = false;

    public static function tableName(): string
    {
        return '{{%test_note}}';
    }

    public function rules(): array
    {
        return [[['body'], 'required'], [['body'], 'string', 'max' => 20], [['step_id'], 'integer']];
    }
}
