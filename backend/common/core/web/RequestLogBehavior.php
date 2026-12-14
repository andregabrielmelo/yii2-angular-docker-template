<?php

declare(strict_types=1);

namespace common\core\web;

use common\core\components\RequestId;
use Yii;
use yii\base\Behavior;
use yii\base\Event;
use yii\base\InvalidCallException;
use yii\di\Instance;
use yii\web\Request;
use yii\web\Response;

/**
 * Gives every response its X-Request-ID header and writes one log line per request (category
 * `request`, level info): method, path, route, status, duration and user. Attached to the
 * response component (`as requestLog`).
 *
 * @extends Behavior<Response>
 */
final class RequestLogBehavior extends Behavior
{
    public const string CATEGORY = 'request';

    /**
     * @return array<string, string>
     */
    public function events(): array
    {
        return [
            Response::EVENT_BEFORE_SEND => 'addRequestIdHeader',
            Response::EVENT_AFTER_SEND => 'logRequest',
        ];
    }

    public function addRequestIdHeader(Event $event): void
    {
        $requestId = Instance::ensure('requestId', RequestId::class);
        $this->response()->getHeaders()->set($requestId->headerName, $requestId->getId());
    }

    public function logRequest(Event $event): void
    {
        $request = Instance::ensure('request', Request::class);
        $message = [
            'method' => $request->getMethod(),
            'path' => '/' . $request->getPathInfo(),
            'route' => Yii::$app?->requestedRoute,
            'status' => $this->response()->statusCode,
            'duration_ms' => round(Yii::getLogger()->getElapsedTime() * 1000, 1),
            'user_id' => CurrentUser::id(),
        ];
        Yii::info($message, self::CATEGORY);
    }

    private function response(): Response
    {
        return $this->owner ?? throw new InvalidCallException(self::class . ' is not attached to a response.');
    }
}
