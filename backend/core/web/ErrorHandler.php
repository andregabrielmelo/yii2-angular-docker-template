<?php

declare(strict_types=1);

namespace app\core\web;

use app\core\exceptions\HasErrorCode;
use app\core\exceptions\ValidationException;
use Error;
use Exception;
use Override;
use Yii;
use yii\db\StaleObjectException;
use yii\helpers\Inflector;
use yii\web\ConflictHttpException;
use yii\web\HttpException;
use yii\web\JsonResponseFormatter;
use yii\web\Response;
use yii\web\XmlResponseFormatter;

/**
 * Writes every error as RFC 9457 problem details, served as application/problem+json (or
 * application/problem+xml when the client asked for XML):
 *
 * ```json
 * {
 *   "type": "about:blank", "title": "Unprocessable entity", "status": 422,
 *   "detail": "The data is invalid.", "code": "validation_failed",
 *   "requestId": "4f6c…", "errors": {"name": ["Name cannot be blank."]}
 * }
 * ```
 *
 * `detail` is the exception's message, whatever the exception; `code` is for programs: an
 * ErrorCode case from an exception implementing HasErrorCode, or the status's name (not_found,
 * conflict…); `errors` maps fields to messages on a 422. A stale optimistic lock is a 409.
 */
final class ErrorHandler extends \yii\web\ErrorHandler
{
    /**
     * @param Error|Exception $exception
     */
    #[Override]
    protected function renderException($exception): void
    {
        // Saving an outdated copy of a record is a conflict, not a server error.
        if ($exception instanceof StaleObjectException) {
            $exception = new ConflictHttpException(Yii::t('app/error', 'Someone else changed this item. Reload it and try again.'), 0, $exception);
        }

        $response = Yii::$app->response;
        $response->formatters[Response::FORMAT_JSON] = [
            'class' => JsonResponseFormatter::class,
            'contentType' => 'application/problem+json; charset=UTF-8',
            'encodeOptions' => JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ];
        $response->formatters[Response::FORMAT_XML] = [
            'class' => XmlResponseFormatter::class,
            'contentType' => 'application/problem+xml',
            'rootTag' => 'problem',
        ];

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
        $status = $exception instanceof HttpException ? $exception->statusCode : 500;
        $title = Response::$httpStatuses[$status] ?? 'Error';

        $problem = [
            'type' => 'about:blank',
            'title' => $title,
            'status' => $status,
            'detail' => $exception->getMessage(),
            // "Not Found" → not_found, "Too Many Requests" → too_many_requests
            'code' => $exception instanceof HasErrorCode ? $exception->getErrorCode()->value : Inflector::slug($title, '_'),
            'requestId' => Yii::$app->requestId->id,
        ];
        if ($exception instanceof ValidationException) {
            $problem['errors'] = $exception->errors;
        }

        return $problem;
    }
}
