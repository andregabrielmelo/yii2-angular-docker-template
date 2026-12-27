<?php

declare(strict_types=1);

namespace app\core\web;

use app\core\components\RequestId;
use app\core\exceptions\ErrorCode;
use app\core\exceptions\HasErrorCode;
use app\core\exceptions\ValidationException;
use Error;
use Exception;
use Override;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\UserException;
use yii\di\Instance;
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
 * `detail` is for people (translated, safe to show); `code` is for programs: an ErrorCode case
 * from an exception implementing HasErrorCode, or the status's name (not_found, forbidden…);
 * `errors` maps fields to messages on a 422. Unexpected exceptions answer a generic 500, logged
 * by the parent; with YII_DEBUG on, the problem also carries the exception (`debug`).
 */
final class ErrorHandler extends \yii\web\ErrorHandler
{
    /**
     * @param Error|Exception $exception
     *
     * @throws InvalidConfigException
     */
    #[Override]
    protected function renderException($exception): void
    {
        if (Yii::$app?->has('response') === true) {
            $response = Instance::ensure('response', Response::class);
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
        }

        parent::renderException($exception);
    }

    /**
     * @param Error|Exception $exception
     *
     * @return array<string, mixed>
     *
     * @throws InvalidConfigException
     */
    #[Override]
    protected function convertExceptionToArray($exception): array
    {
        $status = $exception instanceof HttpException ? $exception->statusCode : 500;
        $errorCode = match (true) {
            $exception instanceof HasErrorCode => $exception->getErrorCode(),
            $status >= 500 => ErrorCode::InternalError,
            default => null,
        };

        $problem = [
            'type' => 'about:blank',
            'title' => Response::$httpStatuses[$status] ?? 'Error',
            'status' => $status,
            'detail' => $this->detail($exception, $errorCode),
            // "Not Found" → not_found, "Too Many Requests" → too_many_requests
            'code' => $errorCode->value ?? trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(Response::$httpStatuses[$status] ?? 'error')), '_'),
            'requestId' => Instance::ensure('requestId', RequestId::class)->getId(),
        ];
        if ($exception instanceof ValidationException) {
            $problem['errors'] = $exception->errors;
        }
        if (YII_DEBUG && !$exception instanceof UserException) {
            $problem['debug'] = [
                'exception' => $exception::class,
                'message' => $exception->getMessage(),
                'file' => $exception->getFile() . ':' . $exception->getLine(),
                'trace' => explode("\n", $exception->getTraceAsString()),
            ];
        }

        return $problem;
    }

    /**
     */
    private function detail(Error|Exception $exception, ?ErrorCode $errorCode): string
    {
        // Messages of HTTP exceptions (and other UserExceptions) are written for clients.
        if ($exception instanceof UserException && $exception->getMessage() !== '') {
            return $exception->getMessage();
        }

        return $errorCode?->message() ?? Yii::t('app/error', 'The request could not be completed.');
    }
}
