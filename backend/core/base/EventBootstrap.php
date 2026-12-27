<?php

declare(strict_types=1);

namespace app\core\base;

use app\core\behaviors\RequestLoggerBehavior;
use Yii;
use yii\base\BootstrapInterface;
use yii\base\Controller;
use yii\base\Event;
use yii\web\Response;

class EventBootstrap implements BootstrapInterface
{
    public function bootstrap($app): void
    {
        Event::on(
            Response::class,
            Response::EVENT_BEFORE_SEND,
            static fn($event)
            => Yii::createObject(RequestLoggerBehavior::class)->beforeSend($event)
        );

        Event::on(
            Controller::class,
            Controller::EVENT_BEFORE_ACTION,
            static fn($event)
            => Yii::createObject(RequestLoggerBehavior::class)->beforeAction()
        );
    }
}
