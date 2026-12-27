<?php

declare(strict_types=1);

namespace app\core\web;

use app\core\exceptions\ValidationException;
use Error;
use Exception;
use Override;
use Yii;
use yii\db\StaleObjectException;
use yii\web\ConflictHttpException;

/**
 * Writes errors in Yii's own shape (yii\web\ErrorHandler::convertExceptionToArray()), plus the
 * field errors of a 422 (ADR 017):
 *
 * ```json
 * {"name": "Unprocessable entity", "message": "The data is invalid.", "code": 2, "status": 422,
 *  "errors": {"name": ["Name cannot be blank."]}}
 * ```
 *
 * `message` is the exception's message for HTTP and user exceptions; anything else is a 500 with
 * Yii's generic message unless YII_DEBUG is on. `code` is the exception's code: 0, or an ErrorCode
 * a client must tell apart (EmailNotConfirmedException). A stale optimistic lock is a 409. The
 * request id is in the X-Request-ID header.
 */
final class ErrorHandler extends \yii\web\ErrorHandler
{
    /**
     * @param Error|Exception $exception
     */
    #[Override]
    protected function renderException($exception): void
    {
        // Saving an outdated copy of a record is a conflict, not a server error. The stale
        // exception is already logged; wrapping it would add it to the body as `previous`.
        if ($exception instanceof StaleObjectException) {
            $exception = new ConflictHttpException(Yii::t('app/error', 'Someone else changed this item. Reload it and try again.'));
        }

        parent::renderException($exception);
    }

    /**
     * @param Error|Exception $exception
     *
     * @return array<string, mixed>
     */
    #[Override]
    protected function convertExceptionToArray($exception): array
    {
        $array = parent::convertExceptionToArray($exception);
        if ($exception instanceof ValidationException) {
            $array['errors'] = $exception->errors;
        }

        return $array;
    }
}
