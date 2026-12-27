<?php

declare(strict_types=1);

namespace app\migrations;

use app\core\db\Migration;
use app\core\models\AuditLog;

/**
 * The audit log (AuditLog), written by AuditLogBehavior: one row per change of an audited model.
 */
final class M261214130000CreateAuditLogTable extends Migration
{
    public function safeUp(): void
    {
        $this->createTable(AuditLog::tableName(), [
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
        $this->createIndex('audit_log_record_idx', AuditLog::tableName(), ['table_name', 'record_id']);
        $this->createIndex('audit_log_user_idx', AuditLog::tableName(), ['user_id']);
        $this->createIndex('audit_log_created_at_idx', AuditLog::tableName(), ['created_at']);
    }

    public function safeDown(): void
    {
        $this->dropTable(AuditLog::tableName());
    }
}
