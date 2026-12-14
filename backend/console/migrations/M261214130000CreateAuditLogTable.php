<?php

declare(strict_types=1);

namespace console\migrations;

use common\core\behaviors\AuditLogBehavior;
use common\core\db\Migration;

/**
 * The audit log written by AuditLogBehavior: one row per change of an audited model.
 */
final class M261214130000CreateAuditLogTable extends Migration
{
    public function safeUp(): void
    {
        $this->createTable(AuditLogBehavior::TABLE, [
            'id' => $this->bigPrimaryKey(),
            'action' => $this->string(16)->notNull(),
            'table_name' => $this->string(128)->notNull(),
            'record_id' => $this->string(64)->notNull(),
            'old_values' => 'jsonb',
            'new_values' => 'jsonb',
            'user_id' => $this->bigInteger(),
            'request_id' => $this->string(128),
            'created_at' => $this->timestamptz()->notNull()->defaultExpression('now()'),
        ]);
        $this->createIndex('audit_log_record_idx', AuditLogBehavior::TABLE, ['table_name', 'record_id']);
        $this->createIndex('audit_log_user_idx', AuditLogBehavior::TABLE, ['user_id']);
        $this->createIndex('audit_log_created_at_idx', AuditLogBehavior::TABLE, ['created_at']);
    }

    public function safeDown(): void
    {
        $this->dropTable(AuditLogBehavior::TABLE);
    }
}
