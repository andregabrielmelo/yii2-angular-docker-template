<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\behaviors\SoftDeleteBehavior;
use Codeception\Test\Unit;
use tests\Support\App\TestItem;
use tests\Support\App\TestTag;
use tests\Support\UnitTester;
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

    public function testANewRecordsDefaultsHaveTheirColumnsTypes(): void
    {
        $item = new TestItem(['name' => 'Manga']);

        // PostgreSQL reports integer defaults as strings ("0"); a create's response must not.
        $this->assertSame(0, $item->version);
        $this->assertTrue($item->active);
        $this->assertTrue($item->save());
        $this->assertSame(0, $item->toArray()['version']);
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
        $this->assertTrue($item->isSoftDeleted());
        $this->assertNull(TestItem::find()->notDeleted()->andWhere(['id' => $item->id])->one());
        $this->assertNotNull(TestItem::find()->onlyDeleted()->andWhere(['id' => $item->id])->one());
        $this->assertNotNull(TestItem::findOne($item->id), 'find() itself does not filter');

        $softDelete = $item->getBehavior('softDelete');
        $this->assertInstanceOf(SoftDeleteBehavior::class, $softDelete);
        $this->assertSame(1, $softDelete->restore());
        $this->assertNotNull(TestItem::find()->notDeleted()->andWhere(['id' => $item->id])->one());
    }

    public function testTheDeletedScopesQualifyTheColumnWithTheQuerysAlias(): void
    {
        $item = $this->item('Caju');
        $item->delete();

        // `i.deleted_at`, not `test_item.deleted_at`, which an aliased query can't see.
        $this->assertNull(TestItem::find()->alias('i')->notDeleted()->andWhere(['i.id' => $item->id])->one());
        $this->assertNotNull(TestItem::find()->alias('i')->onlyDeleted()->andWhere(['i.id' => $item->id])->one());
    }

    public function testFilterDeletedPicksAScopeOrNone(): void
    {
        $kept = $this->item('Kiwi');
        $deleted = $this->item('Lima');
        $deleted->delete();
        $ids = ['id' => [$kept->id, $deleted->id]];

        $this->assertSame([$kept->id], TestItem::find()->filterDeleted(false)->andWhere($ids)->select('id')->column());
        $this->assertSame([$deleted->id], TestItem::find()->filterDeleted(true)->andWhere($ids)->select('id')->column());
        $this->assertSame(2, (int) TestItem::find()->filterDeleted(null)->andWhere($ids)->count());
    }

    public function testForceDeleteRemovesTheRow(): void
    {
        $item = $this->item('Figo');

        $this->assertSame(1, $item->forceDelete());
        $this->assertNull(TestItem::findOne($item->id));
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
        $this->assertSame(0, (int) TestTag::find()->notDeleted()->count());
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
