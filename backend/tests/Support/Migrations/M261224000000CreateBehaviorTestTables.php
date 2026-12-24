<?php

declare(strict_types=1);

namespace tests\Support\Migrations;

use app\core\db\Migration;

/**
 * Tables for the CloneableBehavior and PositionBehavior tests: a test_item owns one test_detail
 * and ordered, soft-deletable test_steps, and each step owns test_notes.
 */
final class M261224000000CreateBehaviorTestTables extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%test_detail}}', [
            'id' => $this->bigPrimaryKey(),
            'item_id' => $this->bigInteger()->notNull(),
            'body' => $this->string(100)->notNull(),
        ]);
        $this->createTable('{{%test_step}}', [
            'id' => $this->bigPrimaryKey(),
            'item_id' => $this->bigInteger()->notNull(),
            'name' => $this->string(100)->notNull(),
            'position' => $this->positionColumn(),
            ...$this->softDeleteColumns(),
        ]);
        $this->addPositionConstraint('{{%test_step}}', ['item_id']);
        $this->createTable('{{%test_note}}', [
            'id' => $this->bigPrimaryKey(),
            'step_id' => $this->bigInteger()->notNull(),
            'body' => $this->string(100)->notNull(),
        ]);
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%test_note}}');
        $this->dropTable('{{%test_step}}');
        $this->dropTable('{{%test_detail}}');
    }
}
