<?php

declare(strict_types=1);

namespace common\core\exceptions;

use Throwable;
use yii\web\ConflictHttpException;

/**
 * An update or delete based on an outdated version of a record (optimistic locking): a 409
 * whose code is stale_record. The client reloads the item and tries again.
 */
final class StaleRecordException extends ConflictHttpException implements HasErrorCode
{
    public function __construct(?string $message = null, ?Throwable $previous = null)
    {
        parent::__construct($message ?? ErrorCode::StaleRecord->message(), 0, $previous);
    }

    public function getErrorCode(): ProblemCode
    {
        return ErrorCode::StaleRecord;
    }
}
