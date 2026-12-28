<?php

declare(strict_types=1);

namespace tests\Support\Migrations;

use app\core\db\Migration;

/**
 * Tables for the tests' own models (tests/Support/App), applied to the test database only
 * (tests/bin/yii):
 *
 * - test_item has every column the core ActiveRecord knows; test_tag has none of them.
 * - CloneableBehavior and PositionBehavior: a test_item owns one test_detail and ordered
 *   test_steps, and each step owns test_notes.
 */
final class M261214000000CreateTestTables extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%test_item}}', [
            'id' => $this->bigPrimaryKey(),
            'name' => $this->string(100)->notNull(),
            'active' => $this->boolean()->notNull()->defaultValue(true),
            'secret_token' => $this->string(100),
            ...$this->versionColumns(),
            ...$this->timestampColumns(),
            ...$this->blameColumns(),
        ]);
        $this->createTable('{{%test_tag}}', [
            'id' => $this->bigPrimaryKey(),
            'item_id' => $this->bigInteger(),
            'label' => $this->string(50)->notNull(),
        ]);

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
        $this->dropTable('{{%test_tag}}');
        $this->dropTable('{{%test_item}}');
    }
}
