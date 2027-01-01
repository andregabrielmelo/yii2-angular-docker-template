<?php

declare(strict_types=1);

namespace app\core\behaviors;

use Random\RandomException;
use Yii;
use yii\base\Behavior;
use yii\web\Response;

/**
 * Logs one line per request (category `request`, level info, with its status) and sends the
 * request id in the `X-Request-ID` header. A failure's details are the error handler's to log: a
 * 5xx reaches the error log with its exception, and a client error (4xx) is only this line.
 * Attached to the web `response` component in config/web.php, so the console never loads it.
 *
 * @extends Behavior<Response>
 */
final class RequestLoggerBehavior extends Behavior
{
    public const string NAME = 'requestLogger';

    /**
     * @return array<string, string>
     */
    public function events(): array
    {
        return [Response::EVENT_BEFORE_SEND => 'beforeSend'];
    }

    /**
     * @throws RandomException
     */
    public function beforeSend(): void
    {
        $response = $this->owner;
        if ($response === null || $response->format === Response::FORMAT_HTML) {
            return;
        }

        $request = Yii::$app->request;
        $requestIdComponent = Yii::$app->requestId;
        $requestId = $requestIdComponent->getId();
        $user = Yii::$app->user;

        $message = [
            'request_id' => $requestId,
            'method' => $request->method,
            'url' => $request->absoluteUrl,
            'status' => $response->statusCode,
            'user_id' => $user->isGuest ? null : $user->id,
        ];

        Yii::info($message, 'request');

        $response->headers->set($requestIdComponent->headerName, $requestId);
    }
}
