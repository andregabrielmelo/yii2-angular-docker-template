<?php

declare(strict_types=1);

namespace app\core\exceptions;

use Yii;

/**
 * The error codes a client must tell apart from other errors with the same status: the `code`
 * of an error response (the exception's code; 0 for every other error). Clients branch on the
 * code or the HTTP status, never on the message, which is translated. The frontend mirrors these
 * numbers (core/types/problem.ts).
 */
enum ErrorCode: int
{
    case EmailNotConfirmed = 1;
    case ValidationFailed = 2;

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
