<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\SoftDeleteBehavior;
use app\core\models\AuditLog;
use tests\Support\App\TestItem;
use tests\Support\App\TestPlainTag;
use tests\Support\App\TestTag;
use tests\Support\TestCase;
use yii\db\Query;

final class AuditLogBehaviorTest extends TestCase
{
    public function testEveryChangeIsRecordedWithOnlyWhatChanged(): void
    {
        $item = new TestItem(['name' => 'Caju', 'secret_token' => 'abc']);
        $item->save();
        $item->name = 'Caju doce';
        $item->save();
        $item->delete();
        $deletedAt = $item->deleted_at;
        $softDelete = $item->getBehavior(SoftDeleteBehavior::NAME);
        $this->assertInstanceOf(SoftDeleteBehavior::class, $softDelete);
        $softDelete->restore();
        $item->hardDelete();

        // A soft delete and a restore are updates like any other.
        $rows = $this->rowsFor((string) $item->id);
        $this->assertSame(['created', 'updated', 'updated', 'updated', 'removed'], array_column($rows, 'action'));

        $created = $this->decode($rows[0]['new_values']);
        $this->assertSame('Caju', $created['name']);
        $this->assertSame(AuditLogBehavior::REDACTED, $created['secret_token']);
        $this->assertArrayNotHasKey('created_at', $created);
        $this->assertArrayNotHasKey('version', $created);

        $this->assertSame(['name' => 'Caju'], $this->decode($rows[1]['old_values']));
        $this->assertSame(['name' => 'Caju doce'], $this->decode($rows[1]['new_values']));

        $this->assertSame(['deleted_at' => null], $this->decode($rows[2]['old_values']));
        $this->assertSame(['deleted_at' => $deletedAt], $this->decode($rows[2]['new_values']));
        $this->assertSame(['deleted_at' => $deletedAt], $this->decode($rows[3]['old_values']));
        $this->assertSame(['deleted_at' => null], $this->decode($rows[3]['new_values']));
        $this->assertNull($rows[4]['new_values']);
        $this->assertSame('test_item', $rows[0]['table_name']);
    }

    public function testASaveThatChangesNothingIsNotRecorded(): void
    {
        $item = new TestItem(['name' => 'Jambo']);
        $item->save();
        $item->save();

        $this->assertCount(1, $this->rowsFor((string) $item->id));
    }

    public function testItWorksOnAPlainYiiActiveRecord(): void
    {
        $tag = new TestPlainTag(['label' => 'plain']);
        $tag->save();
        $tag->label = 'plainer';
        $tag->save();
        $tag->delete();

        $actions = new Query()->select('action')->from(AuditLog::tableName())
            ->where(['table_name' => 'test_tag', 'record_id' => (string) $tag->id])
            ->orderBy(['id' => SORT_ASC])
            ->column();
        $this->assertSame(['created', 'updated', 'removed'], $actions);
    }

    public function testModelsCanOptOut(): void
    {
        $tag = new TestTag(['label' => 'x']);
        $tag->save();

        $this->assertNull($tag->getBehavior(AuditLogBehavior::NAME));
        $this->assertSame(0, (int) new Query()->from(AuditLog::tableName())->where(['table_name' => 'test_tag'])->count());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rowsFor(string $id): array
    {
        /** @var list<array<string, mixed>> */
        return new Query()->from(AuditLog::tableName())
            ->where(['table_name' => 'test_item', 'record_id' => $id])
            ->orderBy(['id' => SORT_ASC])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(mixed $json): array
    {
        $value = is_string($json) ? json_decode($json, true, flags: JSON_THROW_ON_ERROR) : $json;
        $this->assertIsArray($value);

        return $value;
    }
}
