<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\behaviors\SoftDeleteHooks;
use app\core\db\ActiveRecord;

/**
 * A record soft-deleted through an `is_deleted` flag. One named "locked" refuses to be
 * soft-deleted or restored. Its hooks note each call.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_deleted
 * @property string $status
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 *
 * @mixin SoftDeleteBehavior
 */
final class TestFlag extends ActiveRecord implements SoftDeleteHooks
{
    /** @var list<string> */
    public array $hookCalls = [];

    public static function tableName(): string
    {
        return '{{%test_flag}}';
    }

    public function rules(): array
    {
        return [
            [['name'], 'required'],
            [['name'], 'string', 'max' => 100],
        ];
    }

    public function behaviors(): array
    {
        return [
            ...parent::behaviors(),
            SoftDeleteBehavior::NAME => [
                'class' => SoftDeleteBehavior::class,
                'softDeleteAttributeValues' => ['is_deleted' => true],
                'restoreAttributeValues' => ['is_deleted' => false],
            ],
        ];
    }

    public function beforeSoftDelete(): bool
    {
        $this->hookCalls[] = 'beforeSoftDelete';

        return $this->name !== 'locked';
    }

    public function afterSoftDelete(): void
    {
        $this->hookCalls[] = 'afterSoftDelete';
    }

    public function beforeRestore(): bool
    {
        $this->hookCalls[] = 'beforeRestore';

        return $this->name !== 'locked';
    }

    public function afterRestore(): void
    {
        $this->hookCalls[] = 'afterRestore';
    }
}
