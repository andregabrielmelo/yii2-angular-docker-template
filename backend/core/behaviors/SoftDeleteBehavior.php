<?php

declare(strict_types=1);

namespace app\core\behaviors;

use app\core\db\ActiveRecord;
use DateTimeImmutable;
use yii\base\Behavior;
use yii\base\Event;
use yii\base\InvalidCallException;
use yii\base\ModelEvent;

/**
 * Soft delete for a model with a `deleted_at` column: ActiveRecord::delete() calls softDelete(),
 * which sets the column instead of removing the row; restore() clears it. Each raises a before
 * event (cancellable through ModelEvent::$isValid) and an after event, which the audit log and
 * PositionBehavior use. Both run in a transaction, events included: what the handlers write
 * commits or rolls back with the row.
 *
 * @extends Behavior<ActiveRecord>
 */
final class SoftDeleteBehavior extends Behavior
{
    public const string EVENT_BEFORE_SOFT_DELETE = 'beforeSoftDelete';
    public const string EVENT_AFTER_SOFT_DELETE = 'afterSoftDelete';
    public const string EVENT_BEFORE_RESTORE = 'beforeRestore';
    public const string EVENT_AFTER_RESTORE = 'afterRestore';

    public string $attribute = ActiveRecord::DELETED_AT;

    /**
     * @return 1|false 1 when the row is (or already was) deleted, false when an event cancelled it
     */
    public function softDelete(): false|int
    {
        if ($this->record()->getAttribute($this->attribute) !== null) {
            return 1;
        }

        return $this->change(
            new DateTimeImmutable()->format('Y-m-d H:i:s.uP'),
            self::EVENT_BEFORE_SOFT_DELETE,
            self::EVENT_AFTER_SOFT_DELETE,
        );
    }

    /**
     * @return 1|false 1 when the row is (or already was) visible, false when an event cancelled it
     */
    public function restore(): false|int
    {
        if ($this->record()->getAttribute($this->attribute) === null) {
            return 1;
        }

        return $this->change(null, self::EVENT_BEFORE_RESTORE, self::EVENT_AFTER_RESTORE);
    }

    /**
     * @return 1|false
     */
    private function change(?string $value, string $beforeEvent, string $afterEvent): false|int
    {
        /** @var 1|false */
        return $this->record()::getDb()->transaction(fn(): false|int => $this->changeNow($value, $beforeEvent, $afterEvent));
    }

    /**
     * @return 1|false
     */
    private function changeNow(?string $value, string $beforeEvent, string $afterEvent): false|int
    {
        $event = new ModelEvent();
        $this->record()->trigger($beforeEvent, $event);
        if (!$event->isValid) {
            return false;
        }

        $this->record()->setAttribute($this->attribute, $value);
        // Through save(), so the timestamp, blame and version columns change with it.
        $attributes = [$this->attribute];
        foreach ([ActiveRecord::UPDATED_AT, ActiveRecord::UPDATED_BY] as $column) {
            if ($this->record()::hasColumn($column)) {
                $attributes[] = $column;
            }
        }
        if (!$this->record()->save(false, $attributes)) {
            return false;
        }
        $this->record()->trigger($afterEvent, new Event());

        return 1;
    }

    private function record(): ActiveRecord
    {
        return $this->owner ?? throw new InvalidCallException(self::class . ' is not attached to a record.');
    }
}
