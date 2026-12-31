<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\behaviors\SoftDeleteQueryBehavior;
use app\core\db\ActiveRecord;
use app\domain\users\models\User;
use tests\Support\App\TestFlag;
use tests\Support\App\TestTag;
use tests\Support\TestCase;
use yii\base\InvalidConfigException;
use yii\data\ActiveDataProvider;
use yii\db\ActiveQuery;

/**
 * SoftDeleteQueryBehavior's scopes: find() returns every row, notDeleted() and deleted() narrow
 * it with the conditions of the model's SoftDeleteBehavior, qualified with the query's alias.
 */
final class SoftDeleteQueryBehaviorTest extends TestCase
{
    public function testFindReturnsEveryRowAndTheScopesNarrowIt(): void
    {
        [$kept, $deleted] = $this->flags('Ameixa', 'Amora');
        $ids = [$kept->id, $deleted->id];

        $this->assertSame($ids, $this->ids(TestFlag::find()->andWhere(['id' => $ids])));
        $this->assertSame([$kept->id], $this->ids(TestFlag::find()->notDeleted()->andWhere(['id' => $ids])));
        $this->assertSame([$deleted->id], $this->ids(TestFlag::find()->deleted()->andWhere(['id' => $ids])));
    }

    public function testTheConditionUsesTheAliasSetBeforeTheScope(): void
    {
        [$kept, $deleted] = $this->flags('Damasco', 'Durião');
        $query = TestFlag::find()->alias('f')->notDeleted()->andWhere(['f.id' => [$kept->id, $deleted->id]]);

        $this->assertSame([$kept->id], $this->ids($query, 'f.id'));
        $this->assertStringContainsString('"f"."is_deleted"', $query->createCommand()->getRawSql());
    }

    public function testATimeIsDeletedWhenItIsSet(): void
    {
        $sql = User::find()->deleted()->createCommand()->getRawSql();

        $this->assertStringContainsString('NOT ("user"."deleted_at" IS NULL)', $sql);
        $this->assertStringContainsString('"user"."deleted_at" IS NULL', User::find()->notDeleted()->createCommand()->getRawSql());
    }

    public function testADataProviderCountsWhatItLists(): void
    {
        [$kept, $deleted] = $this->flags('Jabuticaba', 'Jambo');
        $provider = new ActiveDataProvider(['query' => TestFlag::find()->notDeleted()->andWhere(['id' => [$kept->id, $deleted->id]])]);

        $this->assertSame(1, $provider->getTotalCount());
        $this->assertCount(1, $provider->getModels());
    }

    public function testTheModelNeedsASoftDeleteBehavior(): void
    {
        $behavior = new SoftDeleteQueryBehavior();
        TestTag::find()->attachBehavior(SoftDeleteQueryBehavior::NAME, $behavior);

        $this->expectException(InvalidConfigException::class);
        $behavior->notDeleted();
    }

    /**
     * A kept flag and a deleted one.
     *
     * @return array{TestFlag, TestFlag}
     */
    private function flags(string $kept, string $deleted): array
    {
        $first = new TestFlag(['name' => $kept]);
        $this->assertTrue($first->save());
        $second = new TestFlag(['name' => $deleted]);
        $this->assertTrue($second->save());
        $this->assertTrue($second->softDelete());

        return [$first, $second];
    }

    /**
     * @param ActiveQuery<covariant ActiveRecord> $query
     *
     * @return list<int>
     */
    private function ids(ActiveQuery $query, string $column = 'id'): array
    {
        return array_values(array_map(intval(...), (clone $query)->select($column)->orderBy($column)->column()));
    }
}
