<?php

declare(strict_types=1);

namespace tests\Unit;

use tests\Support\App\TestItem;
use tests\Support\App\TestTag;
use tests\Support\TestCase;
use yii\db\StaleObjectException;

final class ActiveRecordTest extends TestCase
{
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
    }

    public function testBooleansAreTypecastFromRequestValues(): void
    {
        $item = new TestItem(['name' => 'Kiwi', 'active' => '0']);
        $this->assertTrue($item->validate());
        $this->assertFalse($item->active);

        $item->save();
        $this->assertFalse(TestItem::findOne($item->id)?->active);
    }

    public function testDeleteRemovesTheRow(): void
    {
        $item = $this->item('Figo');

        $this->assertSame(1, $item->delete());
        $this->assertNull(TestItem::find()->andWhere(['id' => $item->id])->one());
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

    public function testAModelUnsetsTheBehaviorsItsTableHasNoColumnsFor(): void
    {
        $tag = new TestTag(['label' => 'fruta']);
        $this->assertTrue($tag->save());

        $this->assertSame(['booleanTypecast'], array_keys($tag->getBehaviors()));
        $this->assertNull($tag->optimisticLock());
        $this->assertSame(1, $tag->delete());
        $this->assertNull(TestTag::findOne($tag->id));
        $this->assertSame(0, (int) TestTag::find()->count());
    }

    private function item(string $name): TestItem
    {
        $item = new TestItem(['name' => $name]);
        $this->assertTrue($item->save(), json_encode($item->getErrors(), JSON_THROW_ON_ERROR));
        $item->refresh();

        return $item;
    }
}
