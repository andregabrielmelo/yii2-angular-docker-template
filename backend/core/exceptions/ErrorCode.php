<?php

declare(strict_types=1);

namespace app\core\exceptions;

use Yii;

/**
 * The core's error codes: the `code` member of a problem details response. Clients branch on
 * the code (or the HTTP status), never on the message, which is translated.
 *
 * HTTP errors that need no code of their own get one from their status
 * (404 → not_found, 403 → forbidden), see app\core\web\ErrorHandler. A case is added only when
 * a client must tell two errors with the same status apart; an exception implementing
 * HasErrorCode gives it.
 */
enum ErrorCode: string
{
    case ValidationFailed = 'validation_failed';
    case EmailNotConfirmed = 'email_not_confirmed';

    /**
     * The default message, in the request's language.
     */
    public function message(): string
    {
        return match ($this) {
            self::ValidationFailed => Yii::t('app/error', 'The data is invalid.'),
            self::EmailNotConfirmed => Yii::t('app/error', 'Confirm your email address before signing in. We can send the link again.'),
        };
    }
}
