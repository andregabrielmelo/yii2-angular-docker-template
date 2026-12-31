<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\ActiveRecord;
use Override;
use Throwable;
use Yii;
use yii\base\InvalidConfigException;

/**
 * A record soft-deleted through an `is_deleted` flag instead of SoftDeleteBehavior's default
 * `deleted_at`, with an optimistic lock: SoftDeleteBehavior's and SoftDeleteQueryBehavior's tests.
 *
 * @property int $id
 * @property string $name
 * @property bool $is_deleted
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 *
 * @mixin SoftDeleteBehavior
 */
final class TestFlag extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%test_flag}}';
    }

    /**
     * @return TestFlagQuery<TestFlag>
     *
     * @throws InvalidConfigException
     */
    #[Override]
    public static function find(): TestFlagQuery
    {
        /** @var TestFlagQuery<TestFlag> */
        return Yii::createObject(TestFlagQuery::class, [self::class]);
    }

    public function optimisticLock(): string
    {
        return 'version';
    }

    public function rules(): array
    {
        return [
            [['name'], 'required'],
            [['name'], 'string', 'max' => 100],
            // A new record doesn't load the column's default, and the behavior compares with false.
            [['is_deleted'], 'default', 'value' => false],
            [['version'], 'default', 'value' => 0],
        ];
    }

    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
        unset($behaviors['blameable']); // no created_by / updated_by

        return [
            ...$behaviors,
            SoftDeleteBehavior::NAME => [
                'class' => SoftDeleteBehavior::class,
                'softDeleteAttributeValues' => ['is_deleted' => true],
                'restoreAttributeValues' => ['is_deleted' => false],
            ],
        ];
    }

    /**
     * Yii's DeleteAction calls delete(): soft-delete, as a model that keeps its deleted rows does.
     *
     * @return false|int 1|false
     *
     * @throws Throwable
     */
    #[Override]
    public function delete(): false|int
    {
        return $this->softDelete() ? 1 : false;
    }
}
