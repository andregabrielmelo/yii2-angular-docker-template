<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\behaviors\SoftDeleteBehavior;
use Codeception\Test\Unit;
use tests\Support\App\TestItem;
use tests\Support\App\TestStep;
use tests\Support\App\TestTag;
use tests\Support\UnitTester;
use yii\base\InvalidCallException;
use yii\db\StaleObjectException;

final class ActiveRecordTest extends Unit
{
    protected UnitTester $tester;

    public function testInsertSetsTimestampsAndStartsVersionAtZero(): void
    {
        $item = $this->item('Manga');

        $this->assertNotEmpty($item->created_at);
        $this->assertSame($item->created_at, $item->updated_at);
        $this->assertSame(0, $item->version);
        $this->assertNull($item->created_by, 'nobody is signed in');
    }

    public function testANewRecordStartsAtVersionZeroSoItsFirstUpdateMatches(): void
    {
        $item = new TestItem(['name' => 'Manga']);
        $this->assertTrue($item->save());
        $this->assertSame(0, $item->toArray()['version']);

        // Without the lock set on insert, the update would look for `version IS NULL`.
        $item->name = 'Manga rosa';
        $this->assertTrue($item->save());
        $this->assertSame(1, $item->version);
    }

    public function testTimestampsAreSerializedAsIso8601BeforeAndAfterReading(): void
    {
        $item = $this->item('Manga');
        $reloaded = TestItem::findOne($item->id);
        $this->assertNotNull($reloaded);

        $pattern = '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$/';
        $this->assertMatchesRegularExpression($pattern, (string) $item->toArray()['created_at']);
        $this->assertSame($item->toArray()['created_at'], $reloaded->toArray()['created_at']);
        $this->assertNull($reloaded->toArray()['deleted_at']);
    }

    public function testBooleansAreTypecastFromRequestValues(): void
    {
        $item = new TestItem(['name' => 'Kiwi', 'active' => '0']);
        $this->assertTrue($item->validate());
        $this->assertFalse($item->active);

        $item->save();
        $this->assertFalse(TestItem::findOne($item->id)?->active);
    }

    public function testDeleteIsSoftAndRestoreBringsItBack(): void
    {
        $item = $this->item('Uva');

        $this->assertSame(1, $item->delete());
        $this->assertTrue($item->isSoftDeleted);
        $this->assertNull(TestItem::findOne($item->id), 'find() leaves soft-deleted rows out');
        $this->assertNotNull(TestItem::find()->onlyDeleted()->andWhere(['id' => $item->id])->one());
        $this->assertTrue($item->refresh(), 'refresh() finds the row anyway');

        $softDelete = $item->softDeleteBehavior;
        $this->assertInstanceOf(SoftDeleteBehavior::class, $softDelete);
        $this->assertSame(1, $softDelete->restore());
        $this->assertNotNull(TestItem::findOne($item->id));
    }

    public function testWithDeletedKeepsEveryRow(): void
    {
        $kept = $this->item('Lima');
        $deleted = $this->item('Limão');
        $deleted->softDelete();

        $ids = TestItem::find()->withDeleted()->andWhere(['id' => [$kept->id, $deleted->id]])->select('id')->column();
        $this->assertEqualsCanonicalizing([$kept->id, $deleted->id], $ids);
        $this->assertSame([$kept->id], TestItem::find()->andWhere(['id' => [$kept->id, $deleted->id]])->select('id')->column());
    }

    public function testTheDefaultScopeStaysUnambiguousInAJoin(): void
    {
        $item = $this->item('Jaca');
        $kept = new TestStep(['item_id' => $item->id, 'name' => 'Kept']);
        $kept->save();
        $deleted = new TestStep(['item_id' => $item->id, 'name' => 'Deleted']);
        $deleted->save();
        $deleted->softDelete();

        // Both tables have deleted_at: the condition names `s.deleted_at`.
        $ids = TestStep::find()->alias('s')->innerJoinWith('item')->andWhere(['s.item_id' => $item->id])->select('s.id')->column();
        $this->assertSame([$kept->id], $ids);
    }

    public function testSoftDeleteNeedsSoftDelete(): void
    {
        $tag = new TestTag(['label' => 'fruta']);
        $tag->save();

        $this->expectException(InvalidCallException::class);
        $tag->softDelete();
    }

    public function testTheDeletedScopesQualifyTheColumnWithTheQuerysAlias(): void
    {
        $item = $this->item('Caju');
        $item->delete();

        // `i.deleted_at`, not `test_item.deleted_at`, which an aliased query can't see.
        $this->assertNull(TestItem::find()->alias('i')->andWhere(['i.id' => $item->id])->one());
        $this->assertNotNull(TestItem::find()->alias('i')->onlyDeleted()->andWhere(['i.id' => $item->id])->one());
    }

    public function testHardDeleteRemovesTheRow(): void
    {
        $item = $this->item('Figo');

        $this->assertSame(1, $item->hardDelete());
        $this->assertNull(TestItem::find()->withDeleted()->andWhere(['id' => $item->id])->one());
    }

    public function testAStaleUpdateThrows(): void
    {
        $item = $this->item('Pera');
        $sameRow = TestItem::findOne($item->id);
        $this->assertNotNull($sameRow);

        $item->name = 'Pera williams';
        $item->save();

        $sameRow->name = 'Pera d\'água';
        $this->expectException(StaleObjectException::class);
        $sameRow->save();
    }

    public function testAModelWithoutTheOptionalColumnsGetsNoneOfTheirBehaviors(): void
    {
        $tag = new TestTag(['label' => 'fruta']);
        $this->assertTrue($tag->save());

        $this->assertSame(['booleanTypecast'], array_keys($tag->getBehaviors()));
        $this->assertNull($tag->optimisticLock());
        $this->assertSame(1, $tag->delete(), 'a hard delete');
        $this->assertNull(TestTag::findOne($tag->id));
        $this->assertSame(0, (int) TestTag::find()->count());
        $this->assertSame(0, (int) TestTag::find()->onlyDeleted()->count());
    }

    private function item(string $name): TestItem
    {
        $item = new TestItem(['name' => $name]);
        $this->assertTrue($item->save(), json_encode($item->getErrors(), JSON_THROW_ON_ERROR));
        $item->refresh();

        return $item;
    }
}
