<?php

declare(strict_types=1);

namespace app\core\behaviors;

use Yii;
use yii\base\Controller;
use yii\base\Event;
use yii\base\InvalidConfigException;
use yii\web\Response;

class RequestLoggerBehavior
{
    /**
     * @return array<string, string>
     */
    public function events(): array
    {
        return [
            Response::EVENT_BEFORE_SEND => 'beforeSend',
            Controller::EVENT_BEFORE_ACTION => 'beforeAction',
        ];
    }

    /**
     * @throws InvalidConfigException
     */
    public function beforeSend(Event $event): void
    {
        /** @var Response $response */
        $response = $event->sender;
        if ($response->format === Response::FORMAT_HTML) {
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
            'user_id' => $user->getIsGuest()
                ? null
                : $user->getId(),
        ];

        $response->isSuccessful ? Yii::info($message, 'request') : Yii::error($message, 'request');

        $response->headers->set($requestIdComponent->headerName, $requestId);
    }

    /**
     * @throws InvalidConfigException
     */
    public function beforeAction(): string
    {
        return Yii::$app->requestId->id;
    }
}
