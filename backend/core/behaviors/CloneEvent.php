<?php

declare(strict_types=1);

namespace app\core\behaviors;

use app\core\db\ActiveRecord;
use yii\base\ModelEvent;

/**
 * CloneableBehavior's events. Before the copy is saved, a handler can change $copy or set
 * $isValid to false to cancel the clone.
 */
final class CloneEvent extends ModelEvent
{
    public ?ActiveRecord $source = null;
    public ?ActiveRecord $copy = null;
}
