<?php

declare(strict_types=1);

namespace app\core\models;

use yii\db\ActiveRecord;

/**
 * One change of an audited model, written by AuditLogBehavior: who made it (user id, request
 * id), to what (table, record id) and how (the old and new values of what changed).
 *
 * Extends Yii's ActiveRecord, not app\core\db\ActiveRecord: that one attaches AuditLogBehavior
 * (each row would audit itself, without end) and the timestamp and blameable behaviors, whose
 * columns this table doesn't have.
 *
 * @property int $id
 * @property string $action
 * @property string $table_name
 * @property string $record_id
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 * @property int|null $user_id
 * @property string|null $request_id
 * @property string $created_at
 */
final class AuditLog extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%audit_log}}';
    }
}
