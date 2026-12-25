<?php

declare(strict_types=1);

namespace app\core\behaviors;

use app\core\components\RequestId;
use app\core\db\ActiveRecord;
use app\core\web\CurrentUser;
use Throwable;
use Yii;
use yii\base\Behavior;
use yii\base\InvalidCallException;
use yii\db\AfterSaveEvent;
use yii\db\BaseActiveRecord;
use yii\db\JsonExpression;

use function array_key_exists;
use function in_array;

/**
 * Records every change of its model in the `audit_log` table: who (user id, request id), what
 * (table, record id) and how (the old and new values of the attributes that changed).
 *
 * Actions: created, updated, deleted (soft delete), restored, removed (the row was deleted).
 * Bookkeeping columns are left out, and values of secret-looking attributes (passwords, tokens,
 * keys) are replaced by "[redacted]", so the log says they changed without saying to what.
 *
 * @extends Behavior<ActiveRecord>
 */
final class AuditLogBehavior extends Behavior
{
    public const string TABLE = '{{%audit_log}}';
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

    public function afterInsert(AfterSaveEvent $event): void
    {
        $this->write('created', null, $this->clean($this->record()->getAttributes()));
    }

    public function afterUpdate(AfterSaveEvent $event): void
    {
        $old = [];
        $new = [];
        foreach ($event->changedAttributes as $name => $oldValue) {
            $newValue = $this->record()->getAttribute((string) $name);
            if ($newValue !== $oldValue) {
                $old[$name] = $oldValue;
                $new[$name] = $newValue;
            }
        }

        $action = 'updated';
        if (array_key_exists(ActiveRecord::DELETED_AT, $new)) {
            $action = $new[ActiveRecord::DELETED_AT] === null ? 'restored' : 'deleted';
        }
        $old = $this->clean($old);
        $new = $this->clean($new);
        if ($new === [] && $old === []) {
            return;
        }

        $this->write($action, $old, $new);
    }

    public function afterDelete(): void
    {
        $this->write('removed', $this->clean($this->record()->getAttributes()), null);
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
     * @param array<string, mixed>|null $old
     * @param array<string, mixed>|null $new
     */
    private function write(string $action, ?array $old, ?array $new): void
    {
        $primaryKey = $this->record()->getPrimaryKey(true);
        $requestId = Yii::$app?->has('requestId') === true ? Yii::$app->get('requestId') : null;

        $db = $this->record()::getDb();
        // Its own transaction (a savepoint inside the caller's), so a failed insert can't abort
        // the caller's transaction in PostgreSQL.
        $transaction = $db->beginTransaction();
        try {
            $db->createCommand()->insert(self::TABLE, [
                'action' => $action,
                'table_name' => $this->record()::getTableSchema()->fullName,
                'record_id' => implode(',', array_map(strval(...), $primaryKey)),
                'old_values' => $old === null ? null : new JsonExpression($old),
                'new_values' => $new === null ? null : new JsonExpression($new),
                'user_id' => CurrentUser::id(),
                'request_id' => $requestId instanceof RequestId ? $requestId->getId() : null,
            ])->execute();
            $transaction->commit();
        } catch (Throwable $e) {
            $transaction->rollBack();
            // The change itself succeeded; losing its audit row is logged, not fatal.
            Yii::error($e, __METHOD__);
        }
    }

    private function record(): ActiveRecord
    {
        return $this->owner ?? throw new InvalidCallException(self::class . ' is not attached to a record.');
    }
}
