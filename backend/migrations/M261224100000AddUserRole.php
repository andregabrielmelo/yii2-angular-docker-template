<?php

declare(strict_types=1);

namespace app\migrations;

use app\core\db\Migration;

/**
 * A user's role becomes a column of the user table (ADR 014): roles are RBAC default roles,
 * applied by app\domain\users\RoleRule, so auth_assignment goes. No CHECK constraint: the roles
 * live in the Role enum, which changes without a migration; the model validates the value.
 */
final class M261224100000AddUserRole extends Migration
{
    public function safeUp(): void
    {
        $this->addColumn('{{%user}}', 'role', $this->string(64)->notNull()->defaultValue('user'));
        // One role per user, so any assignment of an existing user is that role.
        $this->execute(<<<'SQL'
            UPDATE {{%user}} u SET role = a.item_name
            FROM {{%auth_assignment}} a
            JOIN {{%auth_item}} i ON i.name = a.item_name AND i.type = 1
            WHERE a.user_id = CAST(u.id AS varchar)
            SQL);
        $this->createIndex('user_role_idx', '{{%user}}', ['role']);
        $this->dropTable('{{%auth_assignment}}');
    }

    public function safeDown(): void
    {
        $this->createTable('{{%auth_assignment}}', [
            'item_name' => $this->string(64)->notNull(),
            'user_id' => $this->string(64)->notNull(),
            'created_at' => $this->integer(),
            'PRIMARY KEY ([[item_name]], [[user_id]])',
        ]);
        $this->addForeignKey('auth_assignment_item_fk', '{{%auth_assignment}}', 'item_name', '{{%auth_item}}', 'name', 'CASCADE', 'CASCADE');
        $this->createIndex('auth_assignment_user_id_idx', '{{%auth_assignment}}', ['user_id']);
        $this->execute(<<<'SQL'
            INSERT INTO {{%auth_assignment}} (item_name, user_id, created_at)
            SELECT u.role, CAST(u.id AS varchar), CAST(EXTRACT(EPOCH FROM now()) AS integer)
            FROM {{%user}} u
            JOIN {{%auth_item}} i ON i.name = u.role AND i.type = 1
            SQL);
        $this->dropColumn('{{%user}}', 'role');
    }
}
