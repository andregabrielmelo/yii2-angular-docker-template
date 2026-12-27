<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use tests\Support\App\TestFlag;
use tests\Support\App\TestFlagByStatus;
use tests\Support\App\TestItem;
use tests\Support\App\TestStep;
use tests\Support\App\TestTag;
use tests\Support\TestCase;
use yii\data\ActiveDataProvider;

/**
 * ActiveQuery's soft-delete scopes: find() returns every row, notDeleted() and deleted() narrow
 * it with the model's conditions, qualified with the query's alias.
 */
final class ActiveQueryTest extends TestCase
{
    public function testFindReturnsEveryRowAndTheScopesNarrowIt(): void
    {
        [$kept, $deleted] = $this->items('Ameixa', 'Amora');
        $ids = [$kept->id, $deleted->id];

        $this->assertSame($ids, $this->ids(TestItem::find()->andWhere(['id' => $ids])));
        $this->assertSame([$kept->id], $this->ids(TestItem::find()->notDeleted()->andWhere(['id' => $ids])));
        $this->assertSame([$deleted->id], $this->ids(TestItem::find()->deleted()->andWhere(['id' => $ids])));
    }

    public function testAFlagIsMatchedLiterally(): void
    {
        // Set the flag: a new record doesn't load the column's default, and null isn't false.
        $kept = new TestFlag(['name' => 'Kept', 'is_deleted' => false]);
        $kept->save();
        $deleted = new TestFlag(['name' => 'Deleted', 'is_deleted' => false]);
        $deleted->save();
        $deleted->delete();
        $ids = [$kept->id, $deleted->id];

        $this->assertSame([$kept->id], $this->ids(TestFlag::find()->notDeleted()->andWhere(['id' => $ids])));
        $this->assertSame([$deleted->id], $this->ids(TestFlag::find()->deleted()->andWhere(['id' => $ids])));
    }

    public function testTheModelsConditionsCanCombineColumns(): void
    {
        $active = $this->flag('Active', false, 'active');
        $deleted = $this->flag('Deleted', true, 'deleted');
        $archived = $this->flag('Archived', false, 'archived');
        $half = $this->flag('Half', true, 'active');
        $ids = [$active->id, $deleted->id, $archived->id, $half->id];

        $this->assertSame([$active->id], $this->ids(TestFlagByStatus::find()->notDeleted()->andWhere(['id' => $ids])));
        $this->assertSame([$deleted->id], $this->ids(TestFlagByStatus::find()->deleted()->andWhere(['id' => $ids])));
        $this->assertSame($ids, $this->ids(TestFlagByStatus::find()->andWhere(['id' => $ids])));
    }

    public function testTheConditionUsesTheAliasSetBeforeTheScope(): void
    {
        [$kept, $deleted] = $this->items('Damasco', 'Durião');
        $query = TestItem::find()->alias('i')->notDeleted()->andWhere(['i.id' => [$kept->id, $deleted->id]]);

        $this->assertSame([$kept->id], $this->ids($query, 'i.id'));
        $this->assertStringContainsString('"i"."deleted_at" IS NULL', $query->createCommand()->getRawSql());
    }

    public function testAJoinedRelationIsScopedThroughItsCallback(): void
    {
        [$keptItem, $deletedItem] = $this->items('Figo', 'Framboesa');
        $onKept = $this->step($keptItem, 'On kept');
        $onDeleted = $this->step($deletedItem, 'On deleted');
        $ids = [$onKept->id, $onDeleted->id];

        $all = TestStep::find()->innerJoinWith('item', false)->andWhere([TestStep::tableName() . '.id' => $ids]);
        $scoped = TestStep::find()->innerJoinWith(['item' => static fn(ActiveQuery $query): ActiveQuery => $query->notDeleted()], false)
            ->andWhere([TestStep::tableName() . '.id' => $ids]);

        $this->assertSame($ids, $this->ids($all, TestStep::tableName() . '.id'));
        $this->assertSame([$onKept->id], $this->ids($scoped, TestStep::tableName() . '.id'));
    }

    public function testRelationsReturnEveryRowUnlessScoped(): void
    {
        [$item] = $this->items('Goiaba');
        $kept = $this->step($item, 'Kept');
        $deleted = $this->step($item, 'Deleted');
        $deleted->delete();

        $this->assertSame([$kept->id, $deleted->id], $this->ids($item->getSteps()));
        $this->assertSame([$kept->id], $this->ids($item->getSteps()->notDeleted()));
    }

    public function testAModelWithoutSoftDeleteHasNoDeletedRows(): void
    {
        $tag = new TestTag(['label' => 'fruta']);
        $tag->save();

        $this->assertSame([$tag->id], $this->ids(TestTag::find()->notDeleted()->andWhere(['id' => $tag->id])));
        $this->assertSame([], $this->ids(TestTag::find()->deleted()->andWhere(['id' => $tag->id])));
    }

    public function testADataProviderCountsWhatItLists(): void
    {
        [$kept, $deleted] = $this->items('Jabuticaba', 'Jambo');
        $provider = new ActiveDataProvider(['query' => TestItem::find()->notDeleted()->andWhere(['id' => [$kept->id, $deleted->id]])]);

        $this->assertSame(1, $provider->getTotalCount());
        $this->assertCount(1, $provider->getModels());
    }

    public function testRefreshFindsASoftDeletedRecord(): void
    {
        [, $deleted] = $this->items('Kiwi', 'Kinkan');

        $this->assertTrue($deleted->refresh());
        $this->assertNotNull($deleted->deleted_at);
    }

    /**
     * A kept item and a soft-deleted one.
     *
     * @return array{TestItem, TestItem}
     */
    private function items(string $kept, string $deleted = 'Deleted'): array
    {
        $first = new TestItem(['name' => $kept]);
        $first->save();
        $second = new TestItem(['name' => $deleted]);
        $second->save();
        $second->delete();

        return [$first, $second];
    }

    private function step(TestItem $item, string $name): TestStep
    {
        $step = new TestStep(['item_id' => $item->id, 'name' => $name]);
        $step->save();

        return $step;
    }

    private function flag(string $name, bool $isDeleted, string $status): TestFlagByStatus
    {
        $flag = new TestFlagByStatus(['name' => $name, 'is_deleted' => $isDeleted, 'status' => $status]);
        $flag->save();

        return $flag;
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
