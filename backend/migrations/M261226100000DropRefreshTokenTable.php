<?php

declare(strict_types=1);

namespace app\migrations;

use app\core\db\Migration;

/**
 * Sign-in is one JWT for now, with no refresh tokens and no revocation (ADR 027): drops
 * refresh_token and user.token_version. TODO.md has the design that would bring sessions back.
 */
final class M261226100000DropRefreshTokenTable extends Migration
{
    public function safeUp(): void
    {
        $this->dropTable('{{%refresh_token}}');
        $this->dropColumn('{{%user}}', 'token_version');
    }

    public function safeDown(): void
    {
        $this->addColumn('{{%user}}', 'token_version', $this->integer()->notNull()->defaultValue(0));
        // The tokens themselves are gone: the table comes back empty.
        new M261215100100CreateRefreshTokenTable(['db' => $this->db])->safeUp();
    }
}
