<?php

declare(strict_types=1);

namespace app\core\db;

use app\core\behaviors\AuditLogBehavior;
use app\core\behaviors\BooleanTypecastBehavior;
use app\core\helpers\DateHelper;
use yii\behaviors\BlameableBehavior;
use yii\behaviors\TimestampBehavior;
use yii\db\ActiveRecord as YiiActiveRecord;

/**
 * Base class of the app's models. Every model gets the same behaviors, for the columns the
 * migration template (`Migration`'s column sets) gives every table:
 *
 * | Key                                | Behavior                                                         |
 * | ---------------------------------- | ---------------------------------------------------------------- |
 * | BooleanTypecastBehavior::NAME      | booleans typecast from their `boolean` rules                     |
 * | `timestamp`                        | `created_at`, `updated_at` set on insert / update (timestamptz)  |
 * | `blameable`                        | `created_by`, `updated_by`: the signed-in user's id, or null     |
 * | AuditLogBehavior::NAME             | each insert, update and delete written to `audit_log`            |
 *
 * Each behavior works on its own: none knows about another. A model whose table lacks a
 * behavior's columns, or that isn't audited, unsets it (a forgotten one fails on the first save):
 *
 * ```php
 * public function behaviors(): array
 * {
 *     $behaviors = parent::behaviors();
 *     unset($behaviors['blameable'], $behaviors[AuditLogBehavior::NAME]);
 *
 *     return $behaviors;
 * }
 * ```
 *
 * find() returns every row and delete() removes it, as Yii's do. A model that keeps its deleted
 * rows attaches SoftDeleteBehavior, and SoftDeleteQueryBehavior to its query (ADR 018).
 *
 * A model with a `version` column returns it from optimisticLock() and defaults it to 0 in its
 * rules (a new record doesn't load the column's default); a stale update throws
 * StaleObjectException (a 409). fields() is the model's own: what clients see, dates through
 * DateHelper. Gii's template writes all three.
 */
abstract class ActiveRecord extends YiiActiveRecord
{
    /**
     * @return array<int|string, mixed>
     */
    public function behaviors(): array
    {
        return [
            BooleanTypecastBehavior::NAME => BooleanTypecastBehavior::class,
            'timestamp' => [
                'class' => TimestampBehavior::class,
                // The columns are timestamptz: a time string the model can send back at once, not
                // TimestampBehavior's time() nor an Expression (which stays in the model until a
                // refresh). A callable: a plain string would be the time the model was built, not saved.
                'value' => DateHelper::now(...),
            ],
            // Its default value is the signed-in user's id, and null without a `user` component.
            'blameable' => ['class' => BlameableBehavior::class],
            AuditLogBehavior::NAME => [
                'class' => AuditLogBehavior::class,
                'ignored' => ['created_at', 'updated_at', 'created_by', 'updated_by', 'version'],
            ],
        ];
    }
}
