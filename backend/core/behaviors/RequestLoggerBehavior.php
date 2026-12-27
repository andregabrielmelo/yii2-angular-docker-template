<?php

declare(strict_types=1);

namespace app\core\behaviors;

use Yii;
use yii\base\Behavior;
use yii\base\InvalidConfigException;
use yii\web\Response;

/**
 * Logs one line per request (category `request`: info when it succeeded, error otherwise) and
 * sends the request id in the `X-Request-ID` header. Attached to the web `response` component
 * in config/web.php, so the console never loads it.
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
     * @throws InvalidConfigException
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
            'method' => $request->getMethod(),
            'url' => $request->getAbsoluteUrl(),
            'status' => $response->statusCode,
            'user_id' => $user->getIsGuest() ? null : $user->getId(),
        ];

        $response->isSuccessful ? Yii::info($message, 'request') : Yii::error($message, 'request');

        $response->headers->set($requestIdComponent->headerName, $requestId);
    }
}
