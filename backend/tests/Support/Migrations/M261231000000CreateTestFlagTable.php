<?php

declare(strict_types=1);

namespace tests\Support\Migrations;

use app\core\db\Migration;

/**
 * test_flag: a record soft-deleted through an `is_deleted` flag instead of `deleted_at`, for the
 * tests of SoftDeleteBehavior, SoftDeleteQueryBehavior and RestoreAction (ADR 018).
 */
final class M261231000000CreateTestFlagTable extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%test_flag}}', [
            'id' => $this->bigPrimaryKey(),
            'name' => $this->string(100)->notNull(),
            'is_deleted' => $this->boolean()->notNull()->defaultValue(false),
            ...$this->versionColumns(),
            ...$this->timestampColumns(),
        ]);
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%test_flag}}');
    }
}
