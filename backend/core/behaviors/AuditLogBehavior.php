<?php

declare(strict_types=1);

namespace app\core\behaviors;

use app\core\components\RequestId;
use app\core\db\ActiveRecord;
use app\core\models\AuditLog;
use Throwable;
use Yii;
use yii\base\Behavior;
use yii\base\InvalidCallException;
use yii\base\InvalidConfigException;
use yii\db\AfterSaveEvent;
use yii\db\BaseActiveRecord;
use yii\web\User as WebUser;

/**
 * Records every change of its model as an AuditLog row (the `audit_log` table): who (user id,
 * request id), what (table, record id) and how (the old and new values of what changed).
 *
 * Actions: created, updated, deleted (soft delete), restored, removed (the row was deleted).
 * Bookkeeping columns are left out, and values of secret-looking attributes (passwords, tokens,
 * keys) are replaced by "[redacted]", so the log says they changed without saying to what.
 *
 * @extends Behavior<ActiveRecord>
 */
final class AuditLogBehavior extends Behavior
{
    public const string REDACTED = '[redacted]';

    /** @var list<string> Attributes never recorded. */
    public array $ignored = [
        ActiveRecord::CREATED_AT,
        ActiveRecord::UPDATED_AT,
        ActiveRecord::CREATED_BY,
        ActiveRecord::UPDATED_BY,
        ActiveRecord::VERSION,
    ];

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
            BaseActiveRecord::EVENT_AFTER_DELETE => 'afterDelete',
        ];
    }

    /**
     * @throws InvalidConfigException
     */
    public function afterInsert(AfterSaveEvent $event): void
    {
        $this->write('created', null, $this->clean($this->record()->getAttributes()));
    }

    /**
     * @param array<string, mixed>|null $old
     * @param array<string, mixed>|null $new
     * @throws InvalidConfigException
     */
    private function write(string $action, ?array $old, ?array $new): void
    {
        $record = $this->record();
        $primaryKey = $record->getPrimaryKey(true);
        $requestId = Yii::$app?->has('requestId') === true ? Yii::$app->get('requestId') : null;
        // The console has no `user` component, so changes made there have no user id.
        $user = Yii::$app?->has('user') === true ? Yii::$app->get('user') : null;
        $userId = $user instanceof WebUser ? $user->getId() : null;

        $db = $record::getDb();
        // Its own transaction (a savepoint inside the caller's), so a failed insert can't abort
        // the caller's transaction in PostgreSQL.
        $transaction = $db->beginTransaction();
        try {
            $log = new AuditLog();
            $log->action = $action;
            $log->table_name = $record::getTableSchema()->fullName;
            $log->record_id = implode(',', array_map(strval(...), $primaryKey));
            $log->old_values = $old;
            $log->new_values = $new;
            $log->user_id = $userId === null ? null : (int) $userId;
            $log->request_id = $requestId instanceof RequestId ? $requestId->getId() : null;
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

    /**
     * @throws InvalidConfigException
     */
    public function afterUpdate(AfterSaveEvent $event): void
    {
        $record = $this->record();
        $old = [];
        $new = [];
        foreach ($event->changedAttributes as $name => $oldValue) {
            $newValue = $record->getAttribute((string) $name);
            if ($newValue !== $oldValue) {
                $old[$name] = $oldValue;
                $new[$name] = $newValue;
            }
        }

        $action = 'updated';
        $softDelete = $record->getSoftDeleteBehavior();
        if ($softDelete instanceof SoftDeleteBehavior && array_intersect_key($new, $softDelete->softDeleteAttributeValues) !== []) {
            $action = $softDelete->isDeleted() ? 'deleted' : 'restored';
        }
        $old = $this->clean($old);
        $new = $this->clean($new);
        if ($new === [] && $old === []) {
            return;
        }

        $this->write($action, $old, $new);
    }

    /**
     * @throws InvalidConfigException
     */
    public function afterDelete(): void
    {
        $this->write('removed', $this->clean($this->record()->getAttributes()), null);
    }

    private function record(): ActiveRecord
    {
        return $this->owner ?? throw new InvalidCallException(self::class . ' is not attached to a record.');
    }
}
