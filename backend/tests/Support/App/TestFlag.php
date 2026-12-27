<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\ActiveRecord;
use yii\base\ModelEvent;

/**
 * A record soft-deleted through an `is_deleted` flag. One named "locked" refuses to be
 * soft-deleted or restored. Its event handlers note each call.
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
final class TestFlag extends ActiveRecord
{
    /** @var list<string> */
    public array $hookCalls = [];

    public function optimisticLock(): string
    {
        return 'version';
    }

    public static function tableName(): string
    {
        return '{{%test_flag}}';
    }

    public function rules(): array
    {
        return [
            [['name'], 'required'],
            [['name'], 'string', 'max' => 100],
            // The column's default: a new record doesn't load it, and the lock needs a number.
            [['version'], 'default', 'value' => 0],
        ];
    }

    /**
     * @return array<string, bool>
     */
    public static function notDeletedCondition(string $alias): array
    {
        return ["$alias.is_deleted" => false];
    }

    /**
     * @return array<string, bool>
     */
    public static function deletedCondition(string $alias): array
    {
        return ["$alias.is_deleted" => true];
    }

    public function behaviors(): array
    {
        $behaviors = [
            ...parent::behaviors(),
            SoftDeleteBehavior::NAME => [
                'class' => SoftDeleteBehavior::class,
                'softDeleteAttributeValues' => ['is_deleted' => true],
                'restoreAttributeValues' => ['is_deleted' => false],
            ],
        ];
        unset($behaviors['blameable']); // no created_by / updated_by

        return $behaviors;
    }

    /**
     * Records the soft-delete events, and refuses them for a row named "locked".
     */
    public function init(): void
    {
        parent::init();
        $guard = function (string $name): callable {
            return function (ModelEvent $event) use ($name): void {
                $this->hookCalls[] = $name;
                $event->isValid = $this->name !== 'locked';
            };
        };
        $this->on(SoftDeleteBehavior::EVENT_BEFORE_SOFT_DELETE, $guard('beforeSoftDelete'));
        $this->on(SoftDeleteBehavior::EVENT_AFTER_SOFT_DELETE, function (): void {
            $this->hookCalls[] = 'afterSoftDelete';
        });
        $this->on(SoftDeleteBehavior::EVENT_BEFORE_RESTORE, $guard('beforeRestore'));
        $this->on(SoftDeleteBehavior::EVENT_AFTER_RESTORE, function (): void {
            $this->hookCalls[] = 'afterRestore';
        });
    }
}
