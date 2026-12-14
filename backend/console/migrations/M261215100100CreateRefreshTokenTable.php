<?php

declare(strict_types=1);

namespace console\migrations;

use common\core\db\Migration;

/**
 * Refresh tokens (common\core\auth\RefreshTokenService), stored as SHA-256 hashes.
 */
final class M261215100100CreateRefreshTokenTable extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%refresh_token}}', [
            'id' => $this->bigPrimaryKey(),
            'user_id' => $this->bigInteger()->notNull(),
            'family_id' => $this->getDb()->getSchema()->createColumnSchemaBuilder('uuid')->notNull(),
            'token_hash' => $this->char(64)->notNull()->unique(),
            'expires_at' => $this->timestamptz()->notNull(),
            'family_expires_at' => $this->timestamptz()->notNull(),
            'replaced_at' => $this->timestamptz(),
            'replaced_by_id' => $this->bigInteger(),
            'revoked_at' => $this->timestamptz(),
            'user_agent' => $this->string(255),
            'ip' => $this->string(45),
            'created_at' => $this->timestamptz()->notNull()->defaultExpression('now()'),
        ]);
        $this->addForeignKey('refresh_token_user_fk', '{{%refresh_token}}', 'user_id', '{{%user}}', 'id', 'CASCADE');
        $this->createIndex('refresh_token_user_idx', '{{%refresh_token}}', ['user_id']);
        $this->createIndex('refresh_token_family_idx', '{{%refresh_token}}', ['family_id']);
        $this->createIndex('refresh_token_expires_at_idx', '{{%refresh_token}}', ['expires_at']);
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%refresh_token}}');
    }
}
