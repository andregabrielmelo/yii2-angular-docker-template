<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\models\AuditLog;
use Closure;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use tests\Support\App\TestFlag;
use tests\Support\TestCase;
use yii\base\InvalidConfigException;
use yii\base\ModelEvent;
use yii\db\Query;
use yii\db\StaleObjectException;

/**
 * SoftDeleteBehavior on TestFlag, which marks deleted rows with `is_deleted` and has an
 * optimistic lock.
 */
final class SoftDeleteBehaviorTest extends TestCase
{
    public function testSoftDeleteAndRestoreSaveTheValuesThroughSave(): void
    {
        $flag = $this->flag('Caju');
        $this->assertFalse($flag->getIsDeleted());

        $this->assertTrue($flag->softDelete());
        $this->assertTrue($flag->getIsDeleted());
        $this->assertSame(['is_deleted' => true, 'version' => 1], $this->stored($flag));

        $this->assertTrue($flag->restore());
        $this->assertFalse($flag->getIsDeleted());
        $this->assertSame(['is_deleted' => false, 'version' => 2], $this->stored($flag));
    }

    public function testBothAreIdempotent(): void
    {
        $flag = $this->flag('Jambo');
        $events = $this->countEvents($flag);

        $this->assertTrue($flag->restore());
        $this->assertTrue($flag->softDelete());
        $updatedAt = $flag->updated_at;
        $this->assertTrue($flag->softDelete());

        $this->assertSame(['is_deleted' => true, 'version' => 1], $this->stored($flag));
        $this->assertSame($updatedAt, $flag->updated_at);
        $this->assertSame([SoftDeleteBehavior::EVENT_BEFORE_SOFT_DELETE, SoftDeleteBehavior::EVENT_AFTER_SOFT_DELETE], $events());
    }

    public function testEachChangeRaisesItsEvents(): void
    {
        $flag = $this->flag('Amora');
        $events = $this->countEvents($flag);

        $flag->softDelete();
        $flag->restore();

        $this->assertSame([
            SoftDeleteBehavior::EVENT_BEFORE_SOFT_DELETE,
            SoftDeleteBehavior::EVENT_AFTER_SOFT_DELETE,
            SoftDeleteBehavior::EVENT_BEFORE_RESTORE,
            SoftDeleteBehavior::EVENT_AFTER_RESTORE,
        ], $events());
    }

    public function testAStaleVersionThrows(): void
    {
        $flag = $this->flag('Ameixa');
        $sameRow = TestFlag::findOne($flag->id);
        $this->assertNotNull($sameRow);
        $this->assertTrue($flag->softDelete());
        $this->assertTrue($flag->restore());

        $this->expectException(StaleObjectException::class);
        $sameRow->softDelete();
    }

    public function testABeforeHandlerCancelsAndWhatItWroteRollsBack(): void
    {
        $flag = $this->flag('Damasco');
        $flag->on(SoftDeleteBehavior::EVENT_BEFORE_SOFT_DELETE, static function (ModelEvent $event) use ($flag): void {
            TestFlag::updateAll(['name' => 'Written'], ['id' => $flag->id]);
            $event->isValid = false;
        });

        $this->assertFalse($flag->softDelete());

        $this->assertFalse($flag->getIsDeleted());
        $this->assertSame(['name' => 'Damasco', 'is_deleted' => false, 'version' => 0], $this->stored($flag, ['name']));
    }

    public function testAnAfterHandlerRunsInTheTransaction(): void
    {
        $flag = $this->flag('Durião');
        $flag->on(SoftDeleteBehavior::EVENT_AFTER_SOFT_DELETE, static fn(): never => throw new LogicException('After failed.'));

        try {
            $flag->softDelete();
            $this->fail('The handler threw.');
        } catch (LogicException $e) {
            $this->assertSame('After failed.', $e->getMessage());
        }

        $this->assertSame(['is_deleted' => false, 'version' => 0], $this->stored($flag));
    }

    public function testTheAuditLogRecordsAnUpdate(): void
    {
        $flag = $this->flag('Jabuticaba');
        $flag->softDelete();

        $rows = new Query()->from(AuditLog::tableName())
            ->where(['table_name' => 'test_flag', 'record_id' => (string) $flag->id])
            ->orderBy(['id' => SORT_ASC])
            ->all();
        $this->assertSame(['created', 'updated'], array_column($rows, 'action'));
        $newValues = $rows[1]['new_values'];
        $this->assertSame(['is_deleted' => true], is_string($newValues) ? json_decode($newValues, true, flags: JSON_THROW_ON_ERROR) : $newValues);
    }

    public function testByDefaultItSetsDeletedAtToTheTime(): void
    {
        $behavior = new SoftDeleteBehavior();

        $this->assertSame(['deleted_at' => null], $behavior->restoreAttributeValues);
        $value = $behavior->softDeleteAttributeValues['deleted_at'] ?? null;
        $this->assertInstanceOf(Closure::class, $value);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{6}[+-]\d{2}:\d{2}$/', $value(new TestFlag()));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('invalidConfigs')]
    public function testItNeedsValuesForTheSameAttributes(array $config): void
    {
        $this->expectException(InvalidConfigException::class);
        new SoftDeleteBehavior($config);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidConfigs(): array
    {
        return [
            'no values' => [['softDeleteAttributeValues' => [], 'restoreAttributeValues' => []]],
            'other attributes' => [['softDeleteAttributeValues' => ['is_deleted' => true], 'restoreAttributeValues' => ['deleted_at' => null]]],
            'a computed restore value' => [['softDeleteAttributeValues' => ['is_deleted' => true], 'restoreAttributeValues' => ['is_deleted' => static fn(): bool => false]]],
        ];
    }

    private function flag(string $name): TestFlag
    {
        $flag = new TestFlag(['name' => $name]);
        $this->assertTrue($flag->save(), json_encode($flag->errors, JSON_THROW_ON_ERROR));

        return $flag;
    }

    /**
     * The row as stored: `is_deleted`, `version` and the $columns asked for.
     *
     * @param list<string> $columns
     *
     * @return array<string, mixed>
     */
    private function stored(TestFlag $flag, array $columns = []): array
    {
        $row = new Query()->select([...$columns, 'is_deleted', 'version'])->from(TestFlag::tableName())->where(['id' => $flag->id])->one();
        $this->assertIsArray($row);

        return array_map(static fn(mixed $value): mixed => is_numeric($value) ? (int) $value : $value, $row);
    }

    /**
     * Records the behavior's events $flag raises.
     *
     * @return Closure(): list<string> the events so far, in order
     */
    private function countEvents(TestFlag $flag): Closure
    {
        $events = [];
        foreach ([SoftDeleteBehavior::EVENT_BEFORE_SOFT_DELETE, SoftDeleteBehavior::EVENT_AFTER_SOFT_DELETE, SoftDeleteBehavior::EVENT_BEFORE_RESTORE, SoftDeleteBehavior::EVENT_AFTER_RESTORE] as $name) {
            $flag->on($name, static function () use (&$events, $name): void {
                $events[] = $name;
            });
        }

        return static function () use (&$events): array {
            return $events;
        };
    }
}
