<?php

declare(strict_types=1);

namespace app\core\behaviors;

use app\core\db\ActiveRecord;
use app\core\models\AuditLog;
use Throwable;
use Yii;
use yii\base\Behavior;
use yii\base\InvalidConfigException;
use yii\db\AfterSaveEvent;
use yii\db\BaseActiveRecord;
use yii\web\User as WebUser;

/**
 * Records every change of its model as an AuditLog row (the `audit_log` table): who (user id,
 * request id), what (table, record id) and how (the old and new values of what changed).
 *
 * Actions: created, updated, soft_deleted, restored, removed (the row was deleted). Soft delete
 * and restore come from SoftDeleteBehavior's after events; the update their save() raises is left
 * to them, so a plain save() that changes the soft-delete columns isn't recorded: change them
 * through delete() and restore().
 *
 * Bookkeeping columns are left out, and values of secret-looking attributes (passwords, tokens,
 * keys) are replaced by "[redacted]", so the log says they changed without saying to what.
 *
 * @extends Behavior<ActiveRecord>
 *
 * @property ActiveRecord $owner the audited record
 */
final class AuditLogBehavior extends Behavior
{
    /** The name ActiveRecord attaches the behavior with. */
    public const string NAME = 'audit';

    public const string REDACTED = '[redacted]';

    /** @var list<string> Attributes never recorded (ActiveRecord passes its bookkeeping columns). */
    public array $ignored = [];

    /** Attributes whose values are redacted. */
    public string $secretPattern = '/password|secret|token|auth_key|api_key/i';

    /**
     * @return array<string, string>
     */
    public function events(): array
    {
        return [
            BaseActiveRecord::EVENT_AFTER_INSERT => 'afterInsert',
            BaseActiveRecord::EVENT_AFTER_UPDATE => 'afterUpdate',
            SoftDeleteBehavior::EVENT_AFTER_SOFT_DELETE => 'afterSoftDelete',
            SoftDeleteBehavior::EVENT_AFTER_RESTORE => 'afterRestore',
            BaseActiveRecord::EVENT_AFTER_DELETE => 'afterDelete',
        ];
    }

    /**
     * @throws InvalidConfigException
     */
    public function afterInsert(): void
    {
        $this->write('created', null, $this->owner->attributes);
    }

    /**
     * @throws InvalidConfigException
     */
    public function afterUpdate(AfterSaveEvent $event): void
    {
        [$old, $new] = $this->changes($event);
        $softDelete = $this->owner->getBehavior(SoftDeleteBehavior::NAME);
        if ($softDelete instanceof SoftDeleteBehavior && array_intersect_key($new, $softDelete->softDeleteAttributeValues) !== []) {
            // afterSoftDelete() or afterRestore() records it.
            return;
        }

        $this->write('updated', $old, $new);
    }

    /**
     * @throws InvalidConfigException
     */
    public function afterSoftDelete(AfterSaveEvent $event): void
    {
        [$old, $new] = $this->changes($event);
        $this->write('soft_deleted', $old, $new);
    }

    /**
     * @throws InvalidConfigException
     */
    public function afterRestore(AfterSaveEvent $event): void
    {
        [$old, $new] = $this->changes($event);
        $this->write('restored', $old, $new);
    }

    /**
     * @throws InvalidConfigException
     */
    public function afterDelete(): void
    {
        $this->write('removed', $this->owner->attributes, null);
    }

    /**
     * The old and new values of the attributes whose value really changed.
     *
     * @return array{array<string, mixed>, array<string, mixed>}
     */
    private function changes(AfterSaveEvent $event): array
    {
        $old = [];
        $new = [];
        foreach ($event->changedAttributes as $name => $oldValue) {
            $name = (string) $name;
            $newValue = $this->owner->getAttribute($name);
            if ($newValue !== $oldValue) {
                $old[$name] = $oldValue;
                $new[$name] = $newValue;
            }
        }

        return [$old, $new];
    }

    /**
     * Writes one AuditLog row, with only what may be recorded of the values; nothing when no value
     * is left.
     *
     * @param array<array-key, mixed>|null $old
     * @param array<array-key, mixed>|null $new
     *
     * @throws InvalidConfigException
     */
    private function write(string $action, ?array $old, ?array $new): void
    {
        $old = $old === null ? null : $this->clean($old);
        $new = $new === null ? null : $this->clean($new);
        if ($old === [] && $new === []) {
            return;
        }

        $record = $this->owner;
        // The console has no `user` component, so changes made there have no user id.
        $user = Yii::$app->get('user', false);
        $userId = $user instanceof WebUser ? $user->getId() : null;

        $db = $record::getDb();
        // Its own transaction (a savepoint inside the caller's), so a failed insert can't abort
        // the caller's transaction in PostgreSQL.
        $transaction = $db->beginTransaction();
        try {
            $log = new AuditLog();
            $log->action = $action;
            $log->table_name = $record::getTableSchema()->fullName;
            $log->record_id = implode(',', array_map(strval(...), $record->getPrimaryKey(true)));
            $log->old_values = $old;
            $log->new_values = $new;
            $log->user_id = $userId === null ? null : (int) $userId;
            $log->request_id = Yii::$app->requestId->id;
            $log->insert(false);

            $transaction->commit();
        } catch (Throwable $e) {
            $transaction->rollBack();
            // The change itself succeeded; losing its audit row is logged, not fatal.
            Yii::error($e, __METHOD__);
        }
    }

    /**
     * @param array<array-key, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    private function clean(array $attributes): array
    {
        $clean = [];
        foreach ($attributes as $name => $value) {
            $name = (string) $name;
            if (in_array($name, $this->ignored, true)) {
                continue;
            }
            $clean[$name] = preg_match($this->secretPattern, $name) === 1 && $value !== null ? self::REDACTED : $value;
        }

        return $clean;
    }
}
