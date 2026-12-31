<?php

declare(strict_types=1);

namespace tests\Unit;

use Override;
use RuntimeException;
use tests\Support\App\TestItem;
use tests\Support\App\TestStep;
use tests\Support\TestCase;
use yii\db\ActiveRecord as YiiActiveRecord;
use yii\db\IntegrityException;
use yii\db\Query;

final class PositionBehaviorTest extends TestCase
{
    private int $itemId;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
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
        [$stepA, , , $stepD] = $this->steps('A', 'B', 'C', 'D');

        $stepD->position = 1;
        $stepD->save();
        $this->assertOrder(['D', 'A', 'B', 'C']);

        $stepA = $this->reload($stepA);
        $stepA->position = 4;
        $stepA->save();
        $this->assertOrder(['D', 'B', 'C', 'A']);

        $stepA = $this->reload($stepA);
        $stepA->position = 50;
        $stepA->save();
        $this->assertOrder(['D', 'B', 'C', 'A']);
        $this->assertSame(4, $stepA->position);

        $stepA->position = 0;
        $stepA->save();
        $this->assertOrder(['A', 'D', 'B', 'C']);
    }

    public function testTheMoveMethods(): void
    {
        [$stepA, $stepB, $stepC] = $this->steps('A', 'B', 'C');

        $stepC->moveFirst();
        $this->assertOrder(['C', 'A', 'B']);
        $this->reload($stepC)->moveLast();
        $this->assertOrder(['A', 'B', 'C']);
        $this->reload($stepB)->movePrevious();
        $this->assertOrder(['B', 'A', 'C']);
        $this->reload($stepB)->moveNext();
        $this->assertOrder(['A', 'B', 'C']);
        $this->reload($stepA)->moveTo(2);
        $this->assertOrder(['B', 'A', 'C']);
        $this->assertFalse($this->reload($stepB)->movePrevious());
        $this->assertFalse($this->reload($stepB)->moveFirst());
        $this->assertFalse($this->reload($stepC)->moveNext());
        $this->assertFalse($this->reload($stepC)->moveLast());
        $this->assertOrder(['B', 'A', 'C']);
    }

    public function testMovingARowShiftsTheOthers(): void
    {
        [$stepA, $stepB, $stepC, $stepD] = $this->steps('A', 'B', 'C', 'D');

        $this->assertTrue($stepB->moveLast());
        $this->assertSame(4, $stepB->position);
        $this->assertOrder(['A', 'C', 'D', 'B']);

        $this->assertTrue($this->reload($stepD)->moveTo(1));
        $this->assertOrder(['D', 'A', 'C', 'B']);

        $this->assertTrue($this->reload($stepA)->moveNext());
        $this->assertOrder(['D', 'C', 'A', 'B']);

        $this->assertTrue($this->reload($stepC)->movePrevious());
        $this->assertOrder(['C', 'D', 'A', 'B']);
    }

    public function testTheNeighbourHelpers(): void
    {
        [$stepA, $stepB, $stepC, $stepD] = $this->steps('A', 'B', 'C', 'D');
        $other = $this->newItem();
        $this->step('X', null, $other);
        $this->step('Y', null, $other);
        $stepD->delete();
        $stepA = $this->reload($stepA);
        $stepB = $this->reload($stepB);
        $stepC = $this->reload($stepC);

        $this->assertSame(1, $stepA->currentPosition);
        $this->assertSame(3, $stepC->currentPosition);
        $this->assertSame(3, $stepC->countGroupRecords);
        $this->assertSame(3, new TestStep(['item_id' => $this->itemId])->countGroupRecords);
        $this->assertSame(2, new TestStep(['item_id' => $other])->countGroupRecords);

        $this->assertTrue($stepA->isFirst);
        $this->assertFalse($stepA->isLast);
        $this->assertFalse($stepB->isFirst);
        $this->assertFalse($stepB->isLast);
        $this->assertTrue($stepC->isLast);

        $this->assertNull($stepA->findPrevious());
        $this->assertSame($stepA->id, $stepB->findPrevious()?->getPrimaryKey());
        $this->assertSame($stepC->id, $stepB->findNext()?->getPrimaryKey());
        $this->assertNull($stepC->findNext());
        $this->assertSame($stepA, $stepA->findFirst());
        $this->assertSame($stepA->id, $stepC->findFirst()?->getPrimaryKey());
        $this->assertSame($stepC->id, $stepA->findLast()?->getPrimaryKey());
    }

    public function testEachGroupHasItsOwnOrder(): void
    {
        $this->steps('A', 'B');
        $other = $this->newItem();
        $stepX = $this->step('X', null, $other);
        $this->step('Y', 1, $other);

        $this->assertOrder(['A', 'B']);
        $this->assertOrder(['Y', 'X'], $other);
        $this->assertSame(2, $this->reload($stepX)->position);
    }

    public function testMovingToAnotherGroupClosesTheGapAndJoinsTheNewOne(): void
    {
        [, $stepB] = $this->steps('A', 'B', 'C');
        $other = $this->newItem();
        $this->step('X', null, $other);
        $this->step('Y', null, $other);

        $stepB->item_id = $other;
        $stepB->save();
        $this->assertOrder(['A', 'C']);
        $this->assertOrder(['X', 'Y', 'B'], $other);

        $stepB = $this->reload($stepB);
        $stepB->item_id = $this->itemId;
        $stepB->position = 1;
        $stepB->save();
        $this->assertOrder(['B', 'A', 'C']);
        $this->assertOrder(['X', 'Y'], $other);
    }

    public function testDeletingClosesTheGap(): void
    {
        [, $stepB, $stepC] = $this->steps('A', 'B', 'C', 'D');

        $stepB->delete();
        $this->assertOrder(['A', 'C', 'D']);

        $this->reload($stepC)->delete();
        $this->assertOrder(['A', 'D']);
    }

    public function testItsChangesRunInATransaction(): void
    {
        $this->assertTrue(new TestStep()->isTransactional(YiiActiveRecord::OP_INSERT));
        $this->assertTrue(new TestStep()->isTransactional(YiiActiveRecord::OP_DELETE));
        $this->assertFalse(new TestItem()->isTransactional(YiiActiveRecord::OP_UPDATE));
    }

    public function testTheConstraintAcceptsTheOrderAndCatchesDuplicates(): void
    {
        [$stepA, , $stepC] = $this->steps('A', 'B', 'C');
        $stepC->moveFirst();
        $this->reload($stepA)->delete();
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
        return TestStep::find()->andWhere(['id' => $step->id])->one() ?? throw new RuntimeException("Step $step->id is gone.");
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
