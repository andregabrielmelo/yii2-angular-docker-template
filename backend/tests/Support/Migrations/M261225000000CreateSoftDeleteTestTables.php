<?php

declare(strict_types=1);

namespace tests\Support\Migrations;

use app\core\db\Migration;

/**
 * Tables for the SoftDeleteBehavior tests: a test_flag soft-deleted through its `is_deleted`
 * flag (no `deleted_at`), and test_flag_child rows whose foreign key keeps a test_flag in place.
 */
final class M261225000000CreateSoftDeleteTestTables extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%test_flag}}', [
            'id' => $this->bigPrimaryKey(),
            'name' => $this->string(100)->notNull(),
            'is_deleted' => $this->boolean()->notNull()->defaultValue(false),
            'status' => $this->string(20)->notNull()->defaultValue('active'),
            ...$this->versionColumns(),
            ...$this->timestampColumns(),
        ]);
        $this->createTable('{{%test_flag_child}}', [
            'id' => $this->bigPrimaryKey(),
            'flag_id' => $this->bigInteger()->notNull(),
        ]);
        $this->addForeignKey('test_flag_child_flag_id_fk', '{{%test_flag_child}}', 'flag_id', '{{%test_flag}}', 'id', 'RESTRICT');
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%test_flag_child}}');
        $this->dropTable('{{%test_flag}}');
    }
}
