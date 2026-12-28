<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\CloneableBehavior;
use app\core\behaviors\PositionBehavior;
use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;

/**
 * An ordered, soft-deletable step of a test_item, with notes.
 *
 * @property int $id
 * @property int $item_id
 * @property string $name
 * @property int|null $position
 * @property string|null $deleted_at
 * @property-read list<TestNote> $notes
 * @property-read TestItem|null $item
 *
 * @mixin PositionBehavior
 * @mixin CloneableBehavior
 * @mixin SoftDeleteBehavior
 */
final class TestStep extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%test_step}}';
    }

    public function rules(): array
    {
        return [
            [['name', 'item_id'], 'required'],
            [['name'], 'string', 'max' => 100],
            [['item_id', 'position'], 'integer'],
        ];
    }

    /**
     * PositionBehavior locks the group until the transaction ends: every save and delete runs in one.
     *
     * @return array<string, int>
     */
    public function transactions(): array
    {
        return [self::SCENARIO_DEFAULT => self::OP_ALL];
    }

    public function behaviors(): array
    {
        $behaviors = [
            ...parent::behaviors(),
            PositionBehavior::NAME => ['class' => PositionBehavior::class, 'groupAttributes' => ['item_id']],
            // A copy goes last in its group, like a new step.
            CloneableBehavior::NAME => ['class' => CloneableBehavior::class, 'relations' => ['notes'], 'excludedAttributes' => ['position']],
        ];
        // Only `deleted_at`: no timestamps or blame to set, and not audited.
        unset($behaviors['timestamp'], $behaviors['blameable'], $behaviors[AuditLogBehavior::NAME]);
        /** @var array<string, mixed> $softDelete */
        $softDelete = $behaviors[SoftDeleteBehavior::NAME];
        $behaviors[SoftDeleteBehavior::NAME] = ['touchAttributes' => []] + $softDelete;

        return $behaviors;
    }

    /**
     * @return ActiveQuery<TestNote>
     */
    public function getNotes(): ActiveQuery
    {
        /** @var ActiveQuery<TestNote> */
        return $this->hasMany(TestNote::class, ['step_id' => 'id'])->orderBy(['id' => SORT_ASC]);
    }

    /**
     * The item the step belongs to: not one CloneableBehavior can copy.
     *
     * @return ActiveQuery<TestItem>
     */
    public function getItem(): ActiveQuery
    {
        /** @var ActiveQuery<TestItem> */
        return $this->hasOne(TestItem::class, ['id' => 'item_id']);
    }
}
