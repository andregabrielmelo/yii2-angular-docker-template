<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\behaviors\CloneableBehavior;
use app\core\exceptions\ValidationException;
use tests\Support\App\TestDetail;
use tests\Support\App\TestItem;
use tests\Support\App\TestNote;
use tests\Support\App\TestPlainTag;
use tests\Support\App\TestStep;
use tests\Support\App\TestTag;
use tests\Support\TestCase;
use yii\base\InvalidConfigException;
use yii\base\ModelEvent;

final class CloneableBehaviorTest extends TestCase
{
    public function testItCopiesTheColumnsButNotTheOnesTheBaseRecordFills(): void
    {
        $item = new TestItem(['name' => 'Checklist', 'active' => false, 'secret_token' => 'abc']);
        $item->save();
        $item->name = 'Checklist v2';
        $item->save();

        $copy = $item->cloneActiveRecord(['name' => 'Checklist (copy)']);

        $this->assertInstanceOf(TestItem::class, $copy);
        $this->assertNotSame($item->id, $copy->id);
        $this->assertSame('Checklist (copy)', $copy->name);
        $this->assertFalse($copy->active);
        $this->assertSame('abc', $copy->secret_token);
        $this->assertSame(0, TestItem::findOne($copy->id)?->version);
        $this->assertSame('Checklist v2', TestItem::findOne($item->id)?->name);
    }

    public function testItWorksOnAPlainYiiActiveRecord(): void
    {
        $tag = new TestPlainTag(['label' => 'plain', 'item_id' => 7]);
        $tag->save();

        $copy = $tag->cloneActiveRecord(['label' => 'copy']);

        $this->assertInstanceOf(TestPlainTag::class, $copy);
        $this->assertNotSame($tag->id, $copy->id);
        $this->assertSame(7, TestPlainTag::findOne($copy->id)?->item_id);
        $this->assertSame('copy', $copy->label);
    }

    public function testItCopiesTheRecordsItOwnsAndTheirsInOrder(): void
    {
        $item = $this->itemWithEverything();

        $copy = $item->cloneActiveRecord();
        $this->assertInstanceOf(TestItem::class, $copy);

        $this->assertSame(['red', 'green'], array_column(TestTag::find()->where(['item_id' => $copy->id])->orderBy('id')->asArray()->all(), 'label'));
        $this->assertSame('Details', TestDetail::findOne(['item_id' => $copy->id])?->body);

        $steps = TestStep::find()->where(['item_id' => $copy->id])->orderBy('position')->all();
        $this->assertSame(['Second', 'First'], array_map(static fn(TestStep $step): string => $step->name, $steps));
        $this->assertSame([1, 2], array_map(static fn(TestStep $step): ?int => $step->position, $steps));
        $this->assertSame(['a', 'b'], array_column(TestNote::find()->where(['step_id' => $steps[1]->id])->orderBy('id')->asArray()->all(), 'body'));

        // The original is untouched.
        $this->assertSame(2, (int) TestStep::find()->where(['item_id' => $item->id])->count());
        $this->assertSame(2, (int) TestStep::find()->where(['item_id' => $copy->id])->count());
    }

    /**
     * An item with two tags, a detail, and steps "Second", "First" (in that order; "First" has
     * notes a and b).
     */
    private function itemWithEverything(): TestItem
    {
        $item = new TestItem(['name' => 'Checklist']);
        $item->save();
        // As the row is, with its column defaults (`active`), which a new model doesn't load.
        $item->refresh();
        foreach (['red', 'green'] as $label) {
            new TestTag(['item_id' => $item->id, 'label' => $label])->save();
        }
        new TestDetail(['item_id' => $item->id, 'body' => 'Details'])->save();
        $first = new TestStep(['item_id' => $item->id, 'name' => 'First']);
        $first->save();
        new TestStep(['item_id' => $item->id, 'name' => 'Second', 'position' => 1])->save();
        foreach (['a', 'b'] as $body) {
            new TestNote(['step_id' => $first->id, 'body' => $body])->save();
        }

        return $item;
    }

    public function testACopyThatGoesInTheSameGroupGoesLast(): void
    {
        $item = $this->itemWithEverything();
        $first = TestStep::findOne(['item_id' => $item->id, 'name' => 'First']);
        $this->assertInstanceOf(TestStep::class, $first);

        $copy = $first->cloneActiveRecord(['name' => 'First again']);

        $this->assertInstanceOf(TestStep::class, $copy);
        $this->assertSame(3, TestStep::findOne($copy->id)?->position);
        $this->assertSame(2, (int) TestNote::find()->where(['step_id' => $copy->id])->count());
    }

    public function testAnInvalidCopyRollsEverythingBack(): void
    {
        $item = $this->itemWithEverything();
        $before = $this->counts();

        try {
            $item->cloneActiveRecord(['name' => '']);
            $this->fail('An empty name should not be saved.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('name', $e->errors);
        }
        $this->assertSame($before, $this->counts());
    }

    /**
     * @return array<string, int>
     */
    private function counts(): array
    {
        $counts = [];
        foreach ([TestItem::class, TestTag::class, TestDetail::class, TestStep::class, TestNote::class] as $class) {
            $counts[$class] = (int) $class::find()->count();
        }

        return $counts;
    }

    public function testAnInvalidRelatedCopyRollsEverythingBackAndSaysWhere(): void
    {
        $item = $this->itemWithEverything();
        $first = TestStep::findOne(['item_id' => $item->id, 'name' => 'First']);
        $note = new TestNote(['step_id' => $first?->id, 'body' => str_repeat('x', 30)]);
        $note->save(false);
        $before = $this->counts();

        try {
            $item->cloneActiveRecord();
            $this->fail('A note that is too long should not be copied.');
        } catch (ValidationException $e) {
            $this->assertSame(['steps.1.notes.2.body'], array_keys($e->errors));
        }
        $this->assertSame($before, $this->counts());
    }

    public function testABeforeCloneHandlerCanCancel(): void
    {
        $item = $this->itemWithEverything();
        $item->on(CloneableBehavior::EVENT_BEFORE_CLONE, static function (ModelEvent $event): void {
            $event->isValid = false;
        });
        $before = $this->counts();

        $this->assertNull($item->cloneActiveRecord());
        $this->assertSame($before, $this->counts());
    }

    public function testARelationItDoesNotOwnIsAConfigurationError(): void
    {
        $item = $this->itemWithEverything();
        $step = TestStep::findOne(['item_id' => $item->id, 'name' => 'First']);
        $this->assertInstanceOf(TestStep::class, $step);
        $behavior = $step->attachBehavior('copyWithItem', ['class' => CloneableBehavior::class, 'relations' => ['item']]);
        $this->assertInstanceOf(CloneableBehavior::class, $behavior);
        $before = $this->counts();

        $this->expectException(InvalidConfigException::class);
        try {
            $behavior->cloneActiveRecord();
        } finally {
            $this->assertSame($before, $this->counts());
        }
    }
}
