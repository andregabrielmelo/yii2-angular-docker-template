<?php

declare(strict_types=1);

namespace app\core\web;

use app\core\components\RequestId;
use app\core\exceptions\ErrorCode;
use app\core\exceptions\HasErrorCode;
use app\core\exceptions\ProblemCode;
use app\core\exceptions\ValidationException;
use Throwable;
use Yii;
use yii\base\BaseObject;
use yii\base\Event;
use yii\base\InvalidCallException;
use yii\base\UserException;
use yii\di\Instance;
use yii\helpers\Json;
use yii\web\ErrorHandler;
use yii\web\Response;

/**
 * Turns every JSON error response into RFC 9457 problem details, served as
 * application/problem+json:
 *
 * ```json
 * {
 *   "type": "about:blank", "title": "Unprocessable entity", "status": 422,
 *   "detail": "The data is invalid.", "code": "validation_failed",
 *   "requestId": "4f6c…", "errors": {"name": ["Name cannot be blank."]}
 * }
 * ```
 *
 * `detail` is for people (translated, safe to show); `code` is for programs (ErrorCode, or the
 * status's name: not_found, forbidden…); `errors` maps fields to messages on a 422. Unexpected
 * exceptions answer a generic 500 and are logged; with YII_DEBUG on, the problem also carries
 * the exception (`debug`). Every response also gets its X-Request-ID header. Run by the response
 * component's beforeSend event (config/web.php):
 *
 * ```php
 * Yii::createObject(['class' => ResponseHandler::class, 'event' => $event])->formatResponse();
 * ```
 */
final class ResponseHandler extends BaseObject
{
    public const string CONTENT_TYPE = 'application/problem+json; charset=UTF-8';

    /** The response's beforeSend event. */
    public ?Event $event = null;

    public function formatResponse(): void
    {
        $response = $this->response();
        $requestId = Instance::ensure('requestId', RequestId::class);
        $response->getHeaders()->set($requestId->headerName, $requestId->getId());

        if (!$response->getIsClientError() && !$response->getIsServerError()) {
            return;
        }
        // HTML pages (the debug panel, Gii) and files keep Yii's own error output.
        if ($response->format !== Response::FORMAT_JSON) {
            return;
        }

        $exception = Instance::ensure('errorHandler', ErrorHandler::class)->exception;
        $problem = $this->problem($response->statusCode, $exception, $response->data);
        // Written here, since the JSON formatter would set its own Content-Type.
        $response->format = Response::FORMAT_RAW;
        $response->data = Json::encode($problem, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $response->getHeaders()->set('Content-Type', self::CONTENT_TYPE);
    }

    /**
     * @return array<string, mixed>
     */
    private function problem(int $status, ?Throwable $exception, mixed $data): array
    {
        $errors = $exception instanceof ValidationException ? $exception->errors : $this->errorsFrom($data);
        $errorCode = $this->errorCode($status, $exception, $errors);

        $problem = [
            'type' => 'about:blank',
            'title' => Response::$httpStatuses[$status] ?? 'Error',
            'status' => $status,
            'detail' => $this->detail($exception, $errorCode, $data),
            'code' => $errorCode instanceof ProblemCode ? (string) $errorCode->value : $errorCode,
            'requestId' => Instance::ensure('requestId', RequestId::class)->getId(),
        ];
        if ($errors !== []) {
            $problem['errors'] = $errors;
        }
        if (YII_DEBUG && $exception instanceof Throwable && !$exception instanceof UserException) {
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
     * @param array<string, list<string>> $errors
     */
    private function errorCode(int $status, ?Throwable $exception, array $errors): ProblemCode|string
    {
        return match (true) {
            $exception instanceof HasErrorCode => $exception->getErrorCode(),
            $errors !== [] => ErrorCode::ValidationFailed,
            $status >= 500 => ErrorCode::InternalError,
            // "Not Found" → not_found, "Too Many Requests" → too_many_requests
            default => trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(Response::$httpStatuses[$status] ?? 'error')), '_'),
        };
    }

    private function detail(?Throwable $exception, ProblemCode|string $errorCode, mixed $data): string
    {
        // Messages of HTTP exceptions (and other UserExceptions) are written for clients.
        if ($exception instanceof UserException && $exception->getMessage() !== '') {
            return $exception->getMessage();
        }
        if ($errorCode instanceof ProblemCode) {
            return $errorCode->message();
        }
        if (is_array($data) && isset($data['message']) && is_string($data['message']) && $data['message'] !== '') {
            return $data['message'];
        }

        return Yii::t('app/error', 'The request could not be completed.');
    }

    /**
     * Field errors from a response body: the `errors` map of the core Serializer, or Yii's own
     * list of {field, message} pairs.
     *
     * @return array<string, list<string>>
     */
    private function errorsFrom(mixed $data): array
    {
        if (!is_array($data)) {
            return [];
        }
        $items = $data['errors'] ?? (array_is_list($data) ? $data : null);
        if (!is_array($items)) {
            return [];
        }

        $errors = [];
        foreach ($items as $key => $item) {
            if (is_string($key) && is_array($item)) {
                $errors[$key] = array_values(array_map(strval(...), array_filter($item, is_scalar(...))));
            } elseif (is_array($item) && isset($item['field'], $item['message'])) {
                $errors[(string) $item['field']][] = (string) $item['message'];
            }
        }

        return $errors;
    }

    private function response(): Response
    {
        $sender = $this->event?->sender;

        return $sender instanceof Response ? $sender : throw new InvalidCallException(self::class . ' needs the response\'s beforeSend event.');
    }
}
