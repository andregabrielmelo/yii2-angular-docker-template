<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\CloneableBehavior;
use yii\db\ActiveRecord;

/**
 * A test_tag as a plain Yii ActiveRecord, not the core one: the core behaviors work on their own,
 * on any Yii model.
 *
 * @property int $id
 * @property int|null $item_id
 * @property string $label
 *
 * @mixin CloneableBehavior
 */
final class TestPlainTag extends ActiveRecord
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
        return [
            AuditLogBehavior::NAME => AuditLogBehavior::class,
            CloneableBehavior::NAME => CloneableBehavior::class,
        ];
    }
}
