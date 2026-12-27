<?php

declare(strict_types=1);

namespace app\core\db;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\BooleanTypecastBehavior;
use app\core\behaviors\SoftDeleteBehavior;
use DateTimeImmutable;
use Throwable;
use Yii;
use yii\base\InvalidConfigException;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord as YiiActiveRecord;

/**
 * Base class of the app's models. Conventions switch features on by column, so a table gets
 * what its columns ask for and nothing else:
 *
 * | Column                      | Feature                                                          |
 * | --------------------------- | ---------------------------------------------------------------- |
 * | `created_at`, `updated_at`  | Set on insert / update (timestamptz)                             |
 * | `created_by`, `updated_by`  | The signed-in user's id                                          |
 * | `deleted_at`                | Soft delete: delete() sets it; forceDelete() removes the row     |
 * | `version`                   | Optimistic locking: a stale update throws, answered with a 409    |
 *
 * Soft delete can use other columns (a flag, a status): replace the `softDelete` behavior with
 * one configured for them (SoftDeleteBehavior).
 *
 * Every model is audited (AuditLogBehavior) unless it sets `$audited = false`. Booleans are
 * typecast from their `boolean` rules. Timestamp columns are serialized as ISO 8601.
 */
abstract class ActiveRecord extends YiiActiveRecord
{
    public const string CREATED_AT = 'created_at';
    public const string UPDATED_AT = 'updated_at';
    public const string CREATED_BY = 'created_by';
    public const string UPDATED_BY = 'updated_by';
    public const string DELETED_AT = 'deleted_at';
    public const string VERSION = 'version';

    /**
     * @return ActiveQuery<static>
     * @throws InvalidConfigException
     */
    public static function find(): ActiveQuery
    {
        /** @var ActiveQuery<static> */
        return Yii::createObject(ActiveQuery::class, [static::class]);
    }

    /**
     * @return array<int|string, mixed>
     */
    public function behaviors(): array
    {
        // TODO: Talvez adicionar o BlameableBehavior https://www.yiiframework.com/doc/api/2.0/yii-behaviors-blameablebehavior
        return [
            'blameable' => [
                'class' => BlameableBehavior::class,
            ],
            'booleanTypecast' => [
                'class' => BooleanTypecastBehavior::class,
            ],
            'timestamp' => [
                'class' => TimestampBehavior::class,
                // The columns are timestamptz: an ISO string, not TimestampBehavior's time().
                'value' => static fn(): string => new DateTimeImmutable()->format('Y-m-d H:i:s.uP'),
            ],
            SoftDeleteBehavior::NAME => [
                'class' => SoftDeleteBehavior::class,
            ],
            'log' => [
                'class' => AuditLogBehavior::class,
            ],
        ];
    }

    /**
     * Soft-deletes when the model has the `softDelete` behavior, deletes the row otherwise.
     * @throws Throwable
     */
    public function delete(): false|int
    {
        return $this->softDeleteBehavior->softDelete();
    }

    /**
     * The soft-delete behavior, or null on a model without soft delete.
     */
    public function getSoftDeleteBehavior(): ?SoftDeleteBehavior
    {
        $behavior = $this->getBehavior(SoftDeleteBehavior::NAME);

        return $behavior instanceof SoftDeleteBehavior ? $behavior : null;
    }

    public function isSoftDeleted(): bool
    {
        return $this->softDeleteBehavior?->isDeleted();
    }
}
