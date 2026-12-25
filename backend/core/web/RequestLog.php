<?php

declare(strict_types=1);

namespace app\core\web;

use Yii;
use yii\base\BaseObject;
use yii\base\Event;
use yii\base\InvalidCallException;
use yii\di\Instance;
use yii\web\Request;
use yii\web\Response;

/**
 * Writes one log line per request (category `request`, level info): method, path, route,
 * status, duration and user. Run by the response component's afterSend event (config/web.php):
 *
 * ```php
 * Yii::createObject(['class' => RequestLog::class, 'event' => $event])->write();
 * ```
 */
final class RequestLog extends BaseObject
{
    public const string CATEGORY = 'request';

    /** The response's afterSend event. */
    public ?Event $event = null;

    public function write(): void
    {
        $sender = $this->event?->sender;
        $response = $sender instanceof Response ? $sender : throw new InvalidCallException(self::class . ' needs the response\'s afterSend event.');
        $request = Instance::ensure('request', Request::class);
        $message = [
            'method' => $request->getMethod(),
            'path' => '/' . $request->getPathInfo(),
            'route' => Yii::$app?->requestedRoute,
            'status' => $response->statusCode,
            'duration_ms' => round(Yii::getLogger()->getElapsedTime() * 1000, 1),
            'user_id' => CurrentUser::id(),
        ];
        Yii::info($message, self::CATEGORY);
    }
}
