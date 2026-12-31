<?php

declare(strict_types=1);

namespace app\migrations;

use app\core\db\Migration;

/**
 * Users (app\domain\users\models\User). Tokens sent by email (confirmation, password reset) are stored
 * as SHA-256 hashes. A deleted user keeps the row (`deleted_at`, ADR 018); an email address is
 * unique among users that aren't deleted.
 */
final class M261215100000CreateUserTable extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%user}}', [
            'id' => $this->bigPrimaryKey(),
            'email' => $this->string(255)->notNull(),
            'name' => $this->string(100)->notNull(),
            'password_hash' => $this->string(255)->notNull(),
            'status' => $this->string(16)->notNull()->defaultValue('inactive'),
            'email_verification_token' => $this->char(64),
            'email_verification_expires_at' => $this->timestamptz(),
            'password_reset_token' => $this->char(64),
            'password_reset_expires_at' => $this->timestamptz(),
            'last_login_at' => $this->timestamptz(),
            ...$this->versionColumns(),
            ...$this->timestampColumns(),
            ...$this->blameColumns(),
            'deleted_at' => $this->timestamptz(),
        ]);
        $this->execute("ALTER TABLE {{%user}} ADD CONSTRAINT user_status_check CHECK (status IN ('inactive', 'active', 'disabled'))");
        $this->execute('CREATE UNIQUE INDEX user_email_unique ON {{%user}} (email) WHERE deleted_at IS NULL');
        $this->createIndex('user_email_verification_token_unique', '{{%user}}', ['email_verification_token'], true);
        $this->createIndex('user_password_reset_token_unique', '{{%user}}', ['password_reset_token'], true);
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%user}}');
    }
}
