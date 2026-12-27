<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use Codeception\Test\Unit;
use tests\Support\App\TestFlag;
use tests\Support\App\TestFlagByStatus;
use tests\Support\App\TestItem;
use tests\Support\App\TestStep;
use tests\Support\App\TestTag;
use tests\Support\UnitTester;
use yii\base\InvalidConfigException;
use yii\data\ActiveDataProvider;

/**
 * ActiveQuery's soft-delete scopes: find() hides deleted rows, notDeleted(), deleted() and
 * withDeleted() replace each other, and the condition follows aliases, clones, joins and
 * relations.
 */
final class ActiveQueryTest extends Unit
{
    protected UnitTester $tester;

    public function testFindHidesDeletedRowsAndEachScopeReplacesThePrevious(): void
    {
        [$kept, $deleted] = $this->items('Ameixa', 'Amora');
        $ids = [$kept->id, $deleted->id];

        $this->assertSame([$kept->id], $this->ids(TestItem::find()->andWhere(['id' => $ids])));
        $this->assertSame([$kept->id], $this->ids(TestItem::find()->notDeleted()->andWhere(['id' => $ids])));
        $this->assertSame([$deleted->id], $this->ids(TestItem::find()->deleted()->andWhere(['id' => $ids])), 'not "deleted AND not deleted"');
        $this->assertSame($ids, $this->ids(TestItem::find()->deleted()->withDeleted()->andWhere(['id' => $ids])));
        $this->assertSame([$kept->id], $this->ids(TestItem::find()->withDeleted()->deleted()->notDeleted()->andWhere(['id' => $ids])));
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

        $this->assertSame([$kept->id], $this->ids(TestFlag::find()->andWhere(['id' => $ids])));
        $this->assertSame([$deleted->id], $this->ids(TestFlag::find()->deleted()->andWhere(['id' => $ids])));
    }

    public function testSeveralAttributesCombineAndARowInBetweenIsInNeitherScope(): void
    {
        $active = $this->flag('Active', false, 'active');
        $deleted = $this->flag('Deleted', true, 'deleted');
        $archived = $this->flag('Archived', false, 'archived');
        $half = $this->flag('Half', true, 'active');
        $ids = [$active->id, $deleted->id, $archived->id, $half->id];

        $this->assertSame([$active->id], $this->ids(TestFlagByStatus::find()->andWhere(['id' => $ids])));
        $this->assertSame([$deleted->id], $this->ids(TestFlagByStatus::find()->deleted()->andWhere(['id' => $ids])));
        $this->assertSame($ids, $this->ids(TestFlagByStatus::find()->withDeleted()->andWhere(['id' => $ids])));
    }

    public function testExplicitConditionsReplaceTheDerivedOnes(): void
    {
        $active = $this->flag('Active', false, 'active');
        $archived = $this->flag('Archived', false, 'archived');
        $deleted = $this->flag('Deleted', true, 'deleted');
        $ids = [$active->id, $archived->id, $deleted->id];

        $behavior = $this->statusSoftDelete();
        $behavior->notDeletedCondition = ['not', ['status' => 'deleted']];
        $behavior->deletedCondition = ['status' => 'deleted'];
        try {
            $this->assertSame([$active->id, $archived->id], $this->ids(TestFlagByStatus::find()->andWhere(['id' => $ids])));
            $this->assertSame([$deleted->id], $this->ids(TestFlagByStatus::find()->deleted()->andWhere(['id' => $ids])));
        } finally {
            TestFlagByStatus::instance(true);
        }
    }

    public function testAComputedValueThatDoesntRestoreToNullNeedsAnExplicitCondition(): void
    {
        $behavior = $this->statusSoftDelete();
        $behavior->softDeleteAttributeValues = ['status' => static fn(): string => 'deleted ' . date('Y-m-d')];
        $behavior->restoreAttributeValues = ['status' => 'active'];
        try {
            $this->expectException(InvalidConfigException::class);
            TestFlagByStatus::find()->deleted();
        } finally {
            TestFlagByStatus::instance(true);
        }
    }

    public function testAClonedQueryKeepsItsScopeAndCanStillChangeIt(): void
    {
        [$kept, $deleted] = $this->items('Cereja', 'Coco');
        $query = TestItem::find()->andWhere(['id' => [$kept->id, $deleted->id]]);

        $clone = clone $query;
        $this->assertSame([$kept->id], $this->ids($clone));
        $this->assertSame([$kept->id, $deleted->id], $this->ids($clone->withDeleted()));
        $this->assertSame([$kept->id], $this->ids($query), 'the original keeps its own scope');
    }

    public function testTheConditionFollowsTheAliasSetBeforeOrAfterTheScope(): void
    {
        [$kept, $deleted] = $this->items('Damasco', 'Durião');
        $ids = [$kept->id, $deleted->id];

        $after = TestItem::find()->alias('i')->andWhere(['i.id' => $ids]);
        $before = TestItem::find()->withDeleted()->alias('i')->notDeleted()->andWhere(['i.id' => $ids]);
        $renamed = TestItem::find()->alias('x')->alias('i')->andWhere(['i.id' => $ids]);

        foreach ([$after, $before, $renamed] as $query) {
            $this->assertSame([$kept->id], $this->ids($query, 'i.id'));
            $this->assertStringContainsString('"i"."deleted_at" IS NULL', $query->createCommand()->getRawSql());
            $this->assertStringNotContainsString('test_item"."deleted_at', $query->createCommand()->getRawSql());
        }
    }

    public function testJoinWithPutsTheRelationsScopeInTheJoin(): void
    {
        [$keptItem, $deletedItem] = $this->items('Figo', 'Framboesa');
        $onKept = $this->step($keptItem, 'On kept');
        $onDeleted = $this->step($deletedItem, 'On deleted');
        $deletedStep = $this->step($keptItem, 'Deleted step');
        $deletedStep->delete();
        $ids = [$onKept->id, $onDeleted->id, $deletedStep->id];

        foreach (['item', 'item i'] as $relation) {
            $query = TestStep::find()->alias('s')->innerJoinWith($relation, false)->andWhere(['s.id' => $ids]);
            $this->assertSame([$onKept->id], $this->ids($query, 's.id'), "innerJoinWith('$relation')");
        }
        $sql = TestStep::find()->alias('s')->innerJoinWith('item i', false)->createCommand()->getRawSql();
        $this->assertMatchesRegularExpression('/JOIN "test_item" "i" ON .*"i"\."deleted_at" IS NULL/', $sql);
    }

    public function testRelationsLeaveDeletedRecordsOut(): void
    {
        [$item] = $this->items('Goiaba');
        $kept = $this->step($item, 'Kept');
        $this->step($item, 'Deleted')->delete();

        $this->assertSame([$kept->id], array_map(static fn(TestStep $step): int => $step->id, $item->steps), 'lazy');
        $eager = TestItem::find()->with('steps')->andWhere(['id' => $item->id])->one();
        $this->assertInstanceOf(TestItem::class, $eager);
        $this->assertSame([$kept->id], array_map(static fn(TestStep $step): int => $step->id, $eager->steps), 'eager');
    }

    public function testAModelWithoutSoftDeleteHasNoDeletedRows(): void
    {
        $tag = new TestTag(['label' => 'fruta']);
        $tag->save();

        $this->assertSame([$tag->id], $this->ids(TestTag::find()->notDeleted()->andWhere(['id' => $tag->id])));
        $this->assertSame([$tag->id], $this->ids(TestTag::find()->withDeleted()->andWhere(['id' => $tag->id])));
        $this->assertSame([], $this->ids(TestTag::find()->deleted()->andWhere(['id' => $tag->id])));
    }

    public function testADataProviderCountsWhatItLists(): void
    {
        [$kept, $deleted] = $this->items('Jabuticaba', 'Jambo');
        $provider = new ActiveDataProvider(['query' => TestItem::find()->andWhere(['id' => [$kept->id, $deleted->id]])]);

        $this->assertSame(1, $provider->getTotalCount());
        $this->assertCount(1, $provider->getModels());
    }

    public function testRefreshFindsASoftDeletedRecord(): void
    {
        [, $deleted] = $this->items('Kiwi', 'Kinkan');

        $this->assertTrue($deleted->refresh());
        $this->assertNotNull($deleted->deleted_at);
    }

    public function testAnOnConditionAddedAfterTheScopeStaysWhenTheScopeChanges(): void
    {
        [$kept, $deleted] = $this->items('Laranja', 'Lichia');
        $query = TestItem::find()->andOnCondition(['name' => ['Laranja', 'Lichia']])->andWhere(['id' => [$kept->id, $deleted->id]]);

        $this->assertSame([$kept->id, $deleted->id], $this->ids($query->withDeleted()));
        $this->assertSame(['name' => ['Laranja', 'Lichia']], $query->on);
        $this->assertSame([$deleted->id], $this->ids($query->deleted()));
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

    private function statusSoftDelete(): SoftDeleteBehavior
    {
        $behavior = TestFlagByStatus::instance()->softDeleteBehavior;
        $this->assertInstanceOf(SoftDeleteBehavior::class, $behavior);

        return $behavior;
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
