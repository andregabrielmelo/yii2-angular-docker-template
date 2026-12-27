<?php

declare(strict_types=1);

namespace app\core\exceptions;

use Throwable;
use yii\web\ConflictHttpException;

/**
 * Saving a record someone else changed since it was read (a stale `version`): a 409 whose code
 * is stale_record. app\core\rest\Controller turns Yii's StaleObjectException into it.
 */
final class StaleRecordException extends ConflictHttpException implements HasErrorCode
{
    public function __construct(?string $message = null, ?Throwable $previous = null)
    {
        parent::__construct($message ?? ErrorCode::StaleRecord->message(), 0, $previous);
    }

    public function getErrorCode(): ErrorCode
    {
        return ErrorCode::StaleRecord;
    }
}
