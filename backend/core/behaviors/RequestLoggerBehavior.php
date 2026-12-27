<?php

declare(strict_types=1);

namespace app\core\behaviors;

use app\core\components\RequestId;
use Yii;
use yii\base\Controller;
use yii\base\Event;
use yii\base\InvalidConfigException;
use yii\di\Instance;
use yii\web\Request;
use yii\web\Response;
use yii\web\User as WebUser;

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

        $request = Instance::ensure('request', Request::class);
        $requestIdComponent = Instance::ensure('requestId', RequestId::class);
        $requestId = $requestIdComponent->getId();
        $user = Instance::ensure('user', WebUser::class);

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
        return Instance::ensure('requestId', RequestId::class)->getId();
    }
}
