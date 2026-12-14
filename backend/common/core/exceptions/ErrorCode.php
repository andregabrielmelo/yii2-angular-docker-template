<?php

declare(strict_types=1);

namespace common\core\exceptions;

use Yii;

/**
 * Machine-readable error codes: the `code` member of a problem details response. Clients
 * branch on the code (or the HTTP status), never on the message, which is translated.
 *
 * HTTP errors that need no code of their own get one from their status
 * (404 → not_found, 403 → forbidden), see ResponseHandler.
 */
enum ErrorCode: string
{
    case ValidationFailed = 'validation_failed';
    case StaleRecord = 'stale_record';
    case InternalError = 'internal_error';

    /**
     * The default message, in the request's language.
     */
    public function message(): string
    {
        return match ($this) {
            self::ValidationFailed => Yii::t('app/error', 'The data is invalid.'),
            self::StaleRecord => Yii::t('app/error', 'Someone else changed this item. Reload it and try again.'),
            self::InternalError => Yii::t('app/error', 'Something went wrong on our side. Try again later.'),
        };
    }
}
