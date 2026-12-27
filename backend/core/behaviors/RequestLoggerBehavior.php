<?php

declare(strict_types=1);

namespace app\core\behaviors;

use Yii;
use yii\base\Controller;
use yii\base\InvalidConfigException;
use yii\web\Response;

class RequestLoggerBehavior
{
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
    public function beforeSend(object $event): void
    {
        /** @var Response $response */
        $response = $event->sender;
        if ($response->format === Response::FORMAT_HTML) {
            return;
        }

        $request = Yii::$app->request;
        $requestIdComponent = Yii::$app->get('requestId');
        $requestId = $requestIdComponent->id;

        $message = [
            'request_id' => $requestId,
            'method' => $request->method,
            'url' => $request->absoluteUrl,
            'status' => $response->statusCode,
            'user_id' => Yii::$app->user->isGuest
                ? null
                : Yii::$app->user->id,
        ];

        $response->isSuccessful ? Yii::info($message, 'request') : Yii::error($message, 'request');

        $response->headers->set($requestIdComponent->headerName, $requestId);
    }

    /**
     * @throws InvalidConfigException
     */
    public function beforeAction(): string
    {
        return Yii::$app->get('requestId')->id;
    }
}
