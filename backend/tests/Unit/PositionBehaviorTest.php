<?php

declare(strict_types=1);

namespace tests\Unit;

use Codeception\Test\Unit;
use RuntimeException;
use tests\Support\App\TestItem;
use tests\Support\App\TestStep;
use tests\Support\UnitTester;
use yii\db\ActiveRecord as YiiActiveRecord;
use yii\db\IntegrityException;
use yii\db\Query;

final class PositionBehaviorTest extends Unit
{
    protected UnitTester $tester;

    private int $itemId;

    protected function _before(): void
    {
        $this->itemId = $this->newItem();
    }

    public function testNewRowsGoLastUnlessTheyAskForAPlace(): void
    {
        $this->steps('A', 'B', 'C');
        $this->step('D', 2);
        $this->step('E', 99);
        $this->step('F', 0);

        $this->assertOrder(['A', 'D', 'B', 'C', 'E', 'F']);
    }

    public function testSavingAPositionMovesTheRowAndShiftsTheOnesInBetween(): void
    {
        [$a, , , $d] = $this->steps('A', 'B', 'C', 'D');

        $d->position = 1;
        $d->save();
        $this->assertOrder(['D', 'A', 'B', 'C']);

        $a = $this->reload($a);
        $a->position = 4;
        $a->save();
        $this->assertOrder(['D', 'B', 'C', 'A']);

        $a = $this->reload($a);
        $a->position = 50;
        $a->save();
        $this->assertOrder(['D', 'B', 'C', 'A']);
        $this->assertSame(4, $a->position);

        $a->position = 0;
        $a->save();
        $this->assertOrder(['A', 'D', 'B', 'C']);
    }

    public function testTheMoveMethods(): void
    {
        [$a, $b, $c] = $this->steps('A', 'B', 'C');

        $c->moveFirst();
        $this->assertOrder(['C', 'A', 'B']);
        $this->reload($c)->moveLast();
        $this->assertOrder(['A', 'B', 'C']);
        $this->reload($b)->movePrevious();
        $this->assertOrder(['B', 'A', 'C']);
        $this->reload($b)->moveNext();
        $this->assertOrder(['A', 'B', 'C']);
        $this->reload($a)->moveTo(2);
        $this->assertOrder(['B', 'A', 'C']);
        $this->assertFalse($this->reload($b)->movePrevious());
        $this->assertFalse($this->reload($b)->moveFirst());
        $this->assertFalse($this->reload($c)->moveNext());
        $this->assertFalse($this->reload($c)->moveLast());
        $this->assertOrder(['B', 'A', 'C']);
    }

    public function testMovingARowShiftsTheOthers(): void
    {
        [$a, $b, $c, $d] = $this->steps('A', 'B', 'C', 'D');

        $this->assertTrue($b->moveLast());
        $this->assertSame(4, $b->position);
        $this->assertOrder(['A', 'C', 'D', 'B']);

        $this->assertTrue($this->reload($d)->moveTo(1));
        $this->assertOrder(['D', 'A', 'C', 'B']);

        $this->assertTrue($this->reload($a)->moveNext());
        $this->assertOrder(['D', 'C', 'A', 'B']);

        $this->assertTrue($this->reload($c)->movePrevious());
        $this->assertOrder(['C', 'D', 'A', 'B']);
    }

    public function testTheNeighbourHelpers(): void
    {
        [$a, $b, $c, $d] = $this->steps('A', 'B', 'C', 'D');
        $other = $this->newItem();
        $this->step('X', null, $other);
        $this->step('Y', null, $other);
        $d->delete();
        $a = $this->reload($a);
        $b = $this->reload($b);
        $c = $this->reload($c);

        $this->assertSame(1, $a->currentPosition);
        $this->assertSame(3, $c->currentPosition);
        $this->assertNull($this->reload($d)->currentPosition);
        $this->assertSame(3, $c->countGroupRecords);
        $this->assertSame(3, $this->reload($d)->countGroupRecords);
        $this->assertSame(3, new TestStep(['item_id' => $this->itemId])->countGroupRecords);
        $this->assertSame(2, new TestStep(['item_id' => $other])->countGroupRecords);

        $this->assertTrue($a->isFirst);
        $this->assertFalse($a->isLast);
        $this->assertFalse($b->isFirst);
        $this->assertFalse($b->isLast);
        $this->assertTrue($c->isLast);
        $this->assertFalse($this->reload($d)->isFirst);
        $this->assertFalse($this->reload($d)->isLast);

        $this->assertNull($a->findPrevious());
        $this->assertSame($a->id, $b->findPrevious()?->getPrimaryKey());
        $this->assertSame($c->id, $b->findNext()?->getPrimaryKey());
        $this->assertNull($c->findNext());
        $this->assertSame($a, $a->findFirst());
        $this->assertSame($a->id, $c->findFirst()?->getPrimaryKey());
        $this->assertSame($c->id, $a->findLast()?->getPrimaryKey());
        $this->assertNull($this->reload($d)->findNext());
        $this->assertNull($this->reload($d)->findPrevious());
    }

    public function testEachGroupHasItsOwnOrder(): void
    {
        $this->steps('A', 'B');
        $other = $this->newItem();
        $x = $this->step('X', null, $other);
        $this->step('Y', 1, $other);

        $this->assertOrder(['A', 'B']);
        $this->assertOrder(['Y', 'X'], $other);
        $this->assertSame(2, $this->reload($x)->position);
    }

    public function testMovingToAnotherGroupClosesTheGapAndJoinsTheNewOne(): void
    {
        [, $b] = $this->steps('A', 'B', 'C');
        $other = $this->newItem();
        $this->step('X', null, $other);
        $this->step('Y', null, $other);

        $b->item_id = $other;
        $b->save();
        $this->assertOrder(['A', 'C']);
        $this->assertOrder(['X', 'Y', 'B'], $other);

        $b = $this->reload($b);
        $b->item_id = $this->itemId;
        $b->position = 1;
        $b->save();
        $this->assertOrder(['B', 'A', 'C']);
        $this->assertOrder(['X', 'Y'], $other);
    }

    public function testDeletingClosesTheGap(): void
    {
        [, $b, $c] = $this->steps('A', 'B', 'C', 'D');

        $b->hardDelete();
        $this->assertOrder(['A', 'C', 'D']);

        $this->reload($c)->delete();
        $this->assertOrder(['A', 'D']);
        $this->assertNull($this->reload($c)->position);
    }

    public function testARestoredRowRejoinsLast(): void
    {
        [$a] = $this->steps('A', 'B', 'C');
        $a->delete();
        $this->assertOrder(['B', 'C']);

        $a = $this->reload($a);
        $a->restore();
        $this->assertOrder(['B', 'C', 'A']);
        $this->assertSame(3, $a->position);
    }

    public function testItsChangesRunInATransaction(): void
    {
        $this->assertTrue(new TestStep()->isTransactional(YiiActiveRecord::OP_INSERT));
        $this->assertTrue(new TestStep()->isTransactional(YiiActiveRecord::OP_DELETE));
        $this->assertFalse(new TestItem()->isTransactional(YiiActiveRecord::OP_UPDATE));
    }

    public function testTheConstraintAcceptsTheOrderAndCatchesDuplicates(): void
    {
        [$a, , $c] = $this->steps('A', 'B', 'C');
        $c->moveFirst();
        $this->reload($a)->delete();
        $db = TestStep::getDb();
        $db->createCommand('SET CONSTRAINTS ALL IMMEDIATE')->execute();
        $db->createCommand('SET CONSTRAINTS ALL DEFERRED')->execute();

        TestStep::updateAll(['position' => 1], ['item_id' => $this->itemId]);
        $this->expectException(IntegrityException::class);
        $db->createCommand('SET CONSTRAINTS ALL IMMEDIATE')->execute();
    }

    private function newItem(): int
    {
        $item = new TestItem(['name' => 'Checklist']);
        $item->save();

        return $item->id;
    }

    private function step(string $name, ?int $position = null, ?int $itemId = null): TestStep
    {
        $step = new TestStep(['item_id' => $itemId ?? $this->itemId, 'name' => $name, 'position' => $position]);
        $this->assertTrue($step->save(), json_encode($step->getErrors(), JSON_THROW_ON_ERROR));

        return $step;
    }

    /**
     * @return list<TestStep>
     */
    private function steps(string ...$names): array
    {
        return array_values(array_map(fn(string $name): TestStep => $this->step($name), $names));
    }

    private function reload(TestStep $step): TestStep
    {
        return TestStep::find()->withDeleted()->andWhere(['id' => $step->id])->one() ?? throw new RuntimeException("Step $step->id is gone.");
    }

    /**
     * Asserts the group's names in order, and that their positions are exactly 1..n.
     *
     * @param list<string> $names
     */
    private function assertOrder(array $names, ?int $itemId = null): void
    {
        $rows = new Query()
            ->select(['name', 'position'])
            ->from(TestStep::tableName())
            ->where(['item_id' => $itemId ?? $this->itemId])
            ->andWhere(['not', ['position' => null]])
            ->orderBy(['position' => SORT_ASC])
            ->all(TestStep::getDb());
        $this->assertSame($names, array_column($rows, 'name'));
        $this->assertSame(range(1, count($names)), array_map(intval(...), array_column($rows, 'position')));
    }
}
