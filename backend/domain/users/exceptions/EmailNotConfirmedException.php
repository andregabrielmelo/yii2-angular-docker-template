<?php

declare(strict_types=1);

namespace app\domain\users\exceptions;

use app\core\exceptions\ErrorCode;
use Throwable;
use yii\web\ForbiddenHttpException;

/**
 * Signing in before confirming the email address: a 403 whose code is
 * ErrorCode::EmailNotConfirmed, so the client can tell it from a disabled account (also a 403)
 * and offer to send the link again.
 */
final class EmailNotConfirmedException extends ForbiddenHttpException
{
    public function __construct(?string $message = null, ?Throwable $previous = null)
    {
        parent::__construct($message ?? ErrorCode::EmailNotConfirmed->message(), ErrorCode::EmailNotConfirmed->value, $previous);
    }
}
