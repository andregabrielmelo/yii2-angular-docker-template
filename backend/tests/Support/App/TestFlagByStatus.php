<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\ActiveRecord;

/**
 * A test_flag row soft-deleted through two attributes at once, `is_deleted` and `status`. Its
 * conditions combine them: a row whose status is neither `active` nor `deleted` (archived) is in
 * neither scope.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_deleted
 * @property string $status
 */
final class TestFlagByStatus extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%test_flag}}';
    }

    /**
     * @return array<int, mixed>
     */
    public function rules(): array
    {
        return [
            [['name', 'status'], 'string'],
            [['is_deleted'], 'boolean'],
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    public function behaviors(): array
    {
        $behaviors = [
            ...parent::behaviors(),
            SoftDeleteBehavior::NAME => [
                'class' => SoftDeleteBehavior::class,
                'softDeleteAttributeValues' => ['is_deleted' => true, 'status' => TestFlagStatus::Deleted],
                'restoreAttributeValues' => ['is_deleted' => false, 'status' => TestFlagStatus::Active],
            ],
        ];
        unset($behaviors['blameable']); // no created_by / updated_by

        return $behaviors;
    }

    /**
     * @return array<mixed>
     */
    public static function notDeletedCondition(string $alias): array
    {
        return ['and', ["$alias.is_deleted" => false], ["$alias.status" => TestFlagStatus::Active->value]];
    }

    /**
     * @return array<mixed>
     */
    public static function deletedCondition(string $alias): array
    {
        return ['and', ["$alias.is_deleted" => true], ["$alias.status" => TestFlagStatus::Deleted->value]];
    }
}
