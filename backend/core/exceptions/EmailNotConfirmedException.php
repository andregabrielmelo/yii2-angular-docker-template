<?php

declare(strict_types=1);

namespace app\core\exceptions;

use Throwable;
use yii\web\ForbiddenHttpException;

/**
 * Signing in before confirming the email address: a 403 whose code is email_not_confirmed, so
 * the client can tell it from a disabled account (also a 403) and offer to send the link again.
 */
final class EmailNotConfirmedException extends ForbiddenHttpException implements HasErrorCode
{
    public function __construct(?string $message = null, ?Throwable $previous = null)
    {
        parent::__construct($message ?? ErrorCode::EmailNotConfirmed->message(), 0, $previous);
    }

    public function getErrorCode(): ProblemCode
    {
        return ErrorCode::EmailNotConfirmed;
    }
}
