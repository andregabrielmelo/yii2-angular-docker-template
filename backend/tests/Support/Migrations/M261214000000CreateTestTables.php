<?php

declare(strict_types=1);

namespace tests\Support\Migrations;

use common\core\db\Migration;

/**
 * Tables for the tests' own models, applied to the test database only (YII_ENV=test).
 * test_item has every column the core ActiveRecord knows; test_tag has none of them.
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
            ...$this->softDeleteColumns(),
        ]);
        $this->createTable('{{%test_tag}}', [
            'id' => $this->bigPrimaryKey(),
            'item_id' => $this->bigInteger(),
            'label' => $this->string(50)->notNull(),
        ]);
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%test_tag}}');
        $this->dropTable('{{%test_item}}');
    }
}
