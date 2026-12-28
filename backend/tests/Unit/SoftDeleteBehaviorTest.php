<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\behaviors\SoftDeleteBehavior;
use app\core\models\AuditLog;
use tests\Support\App\TestFlag;
use tests\Support\App\TestFlagStatus;
use tests\Support\App\TestItem;
use tests\Support\App\TestPlainItem;
use tests\Support\TestCase;
use yii\base\InvalidConfigException;
use yii\base\ModelEvent;
use yii\db\AfterSaveEvent;
use yii\db\Query;

final class SoftDeleteBehaviorTest extends TestCase
{
    public function testAFlagIsSetAndClearedAndTheScopesFollowIt(): void
    {
        $flag = $this->flag('Caqui');
        $version = $flag->version;

        $this->assertSame(1, $flag->delete());
        $this->assertTrue($flag->is_deleted);
        $this->assertTrue($flag->isDeleted());
        $this->assertSame($version + 1, $flag->version);
        $this->assertNull(TestFlag::find()->notDeleted()->andWhere(['id' => $flag->id])->one());
        $this->assertNotNull(TestFlag::find()->deleted()->andWhere(['id' => $flag->id])->one());

        $this->assertSame(1, $flag->restore());
        $this->assertFalse($flag->is_deleted);
        $this->assertFalse($flag->isDeleted());
        $this->assertNotNull(TestFlag::find()->notDeleted()->andWhere(['id' => $flag->id])->one());
        $this->assertSame(['updated', 'updated'], $this->auditActions('test_flag', $flag->id));
    }

    public function testItWorksOnAPlainYiiActiveRecord(): void
    {
        $item = new TestPlainItem(['name' => 'Plain']);
        $item->save();

        $this->assertSame(1, $item->softDelete());
        $this->assertTrue($item->isDeleted());
        $this->assertTrue($item->refresh());
        $this->assertNotNull($item->deleted_at);

        $this->assertSame(1, $item->restore());
        $this->assertTrue($item->refresh());
        $this->assertNull($item->deleted_at);
    }

    public function testDeletingTwiceOrRestoringAVisibleRowChangesNothing(): void
    {
        $flag = $this->flag('Lima');
        $this->assertSame(1, $flag->restore());
        $flag->delete();
        $version = $flag->version;

        $this->assertSame(1, $flag->delete());
        $this->assertSame($version, $flag->version);
        $this->assertSame(['beforeSoftDelete', 'afterSoftDelete'], $flag->hookCalls);
    }

    public function testTheAfterEventCarriesTheOldValues(): void
    {
        $flag = $this->flag('Pitanga');
        $changed = null;
        $flag->on(SoftDeleteBehavior::EVENT_AFTER_SOFT_DELETE, static function (AfterSaveEvent $event) use (&$changed): void {
            $changed = $event->changedAttributes;
        });

        $flag->delete();

        $this->assertSame(['is_deleted' => false], $changed);
    }

    public function testTheAfterEventCarriesAnAttributeTheModelNeverLoaded(): void
    {
        // A new model doesn't load its column defaults, so `deleted_at` isn't among its old values.
        $item = new TestItem(['name' => 'Cajá']);
        $item->save();
        $changed = null;
        $item->on(SoftDeleteBehavior::EVENT_AFTER_SOFT_DELETE, static function (AfterSaveEvent $event) use (&$changed): void {
            $changed = $event->changedAttributes;
        });

        $item->delete();

        $this->assertSame(['deleted_at' => null], $changed);
    }

    public function testSafeDeleteRemovesTheRowWhenNothingPointsAtIt(): void
    {
        $flag = $this->flag('Acerola');

        $this->assertSame(1, $flag->safeDelete());
        $this->assertNull(TestFlag::find()->andWhere(['id' => $flag->id])->one());
    }

    public function testSafeDeleteFallsBackToSoftDeleteOnAForeignKey(): void
    {
        $flag = $this->flag('Graviola');
        TestFlag::getDb()->createCommand()->insert('{{%test_flag_child}}', ['flag_id' => $flag->id])->execute();

        $this->assertSame(1, $flag->safeDelete());
        $this->assertTrue(TestFlag::find()->andWhere(['id' => $flag->id])->one()?->is_deleted);
    }

    public function testHooksRunAroundTheChangeAndCanCancelIt(): void
    {
        $flag = $this->flag('Umbu');
        $flag->delete();
        $flag->restore();
        $this->assertSame(['beforeSoftDelete', 'afterSoftDelete', 'beforeRestore', 'afterRestore'], $flag->hookCalls);

        $locked = $this->flag('locked');
        $this->assertFalse($locked->delete());
        $this->assertFalse(TestFlag::find()->andWhere(['id' => $locked->id])->one()?->is_deleted);
    }

    public function testABeforeEventCanCancelARestore(): void
    {
        $flag = $this->flag('Jaca');
        $flag->delete();
        $flag->on(SoftDeleteBehavior::EVENT_BEFORE_RESTORE, static function (ModelEvent $event): void {
            $event->isValid = false;
        });

        $this->assertFalse($flag->restore());
        $this->assertTrue(TestFlag::find()->andWhere(['id' => $flag->id])->one()?->is_deleted);
    }

    public function testEnumsAreStoredAsTheirValueAndCallableStringsAsThemselves(): void
    {
        $flag = $this->flag('Sapoti');
        $flag->attachBehavior(SoftDeleteBehavior::NAME, [
            'class' => SoftDeleteBehavior::class,
            'softDeleteAttributeValues' => ['status' => TestFlagStatus::Deleted],
            'restoreAttributeValues' => ['status' => TestFlagStatus::Active],
        ]);
        $flag->delete();
        $this->assertSame('deleted', $this->statusOf($flag));
        $flag->restore();
        $this->assertSame('active', $this->statusOf($flag));

        $flag->attachBehavior(SoftDeleteBehavior::NAME, [
            'class' => SoftDeleteBehavior::class,
            'softDeleteAttributeValues' => ['status' => 'date'],
            'restoreAttributeValues' => ['status' => 'active'],
        ]);
        $flag->delete();
        $this->assertSame('date', $this->statusOf($flag));
    }

    public function testAnUnknownAttributeFailsWhenUsed(): void
    {
        $item = new TestItem(['name' => 'Trash']);
        $this->assertTrue($item->save());
        $item->attachBehavior(SoftDeleteBehavior::NAME, [
            'class' => SoftDeleteBehavior::class,
            'softDeleteAttributeValues' => ['is_trashed' => true],
            'restoreAttributeValues' => ['is_trashed' => false],
        ]);

        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionMessage('"is_trashed"');
        $item->delete();
    }

    public function testAMissingRestoreValueFailsOnAttach(): void
    {
        $this->expectException(InvalidConfigException::class);
        new TestFlag()->attachBehavior(SoftDeleteBehavior::NAME, [
            'class' => SoftDeleteBehavior::class,
            'softDeleteAttributeValues' => ['is_deleted' => true],
        ]);
    }

    private function statusOf(TestFlag $flag): mixed
    {
        return new Query()->select('status')->from('{{%test_flag}}')->where(['id' => $flag->id])->scalar();
    }

    private function flag(string $name): TestFlag
    {
        $flag = new TestFlag(['name' => $name]);
        $this->assertTrue($flag->save());
        // As the row is: is_deleted is the column's default, which a new model doesn't load.
        $flag->refresh();

        return $flag;
    }

    /**
     * @return list<string>
     */
    private function auditActions(string $table, int $id): array
    {
        /** @var list<string> */
        return new Query()->select('action')->from(AuditLog::tableName())
            ->where(['table_name' => $table, 'record_id' => (string) $id])
            ->andWhere(['not', ['action' => 'created']])
            ->orderBy(['id' => SORT_ASC])
            ->column();
    }
}
