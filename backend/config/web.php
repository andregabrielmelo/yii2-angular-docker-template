<?php

declare(strict_types=1);

use app\core\auth\RefreshCookie;
use app\core\models\User;
use app\core\web\RequestLog;
use app\core\web\ResponseHandler;
use app\modules\auth\Module as AuthModule;
use app\modules\users\Module as UsersModule;
use yii\base\Event;
use yii\debug\Module as DebugModule;
use yii\filters\ContentNegotiator;
use yii\web\JsonParser;
use yii\web\Response;

$params = require __DIR__ . '/params.php';

$config = [
    'id' => 'app-api',
    'basePath' => dirname(__DIR__),
    'controllerNamespace' => 'app\controllers',
    'bootstrap' => ['log', 'contentNegotiator'],
    'modules' => [
        'auth' => AuthModule::class,
        'users' => UsersModule::class,
    ],
    'components' => [
        // Who is calling: the bearer token's user (app\core\rest\Controller authenticates).
        'user' => [
            'identityClass' => User::class,
            'enableSession' => false,
            'loginUrl' => null,
        ],
        'refreshCookie' => [
            'class' => RefreshCookie::class,
            // Off only for plain-HTTP development (compose.yaml).
            'secure' => filter_var(env('AUTH_COOKIE_SECURE'), FILTER_VALIDATE_BOOL),
        ],
        // The response language, from Accept-Language, as the app starts: errors raised
        // before any controller runs (404) are translated too. See params 'languages'.
        'contentNegotiator' => [
            'class' => ContentNegotiator::class,
            'languages' => $params['languages'],
        ],
        'request' => [
            // No cookie Yii reads needs signing (the refresh token is looked up by its hash),
            // and a bearer-token API has no CSRF to check.
            'enableCookieValidation' => false,
            'enableCsrfValidation' => false,
            'parsers' => [
                'application/json' => JsonParser::class,
            ],
        ],
        'response' => [
            'class' => Response::class,
            'format' => Response::FORMAT_JSON,
            // Every error as problem details, and the X-Request-ID header.
            'on beforeSend' => static function (Event $event): void {
                Yii::createObject(['class' => ResponseHandler::class, 'event' => $event])->formatResponse();
            },
            // One log line per request.
            'on afterSend' => static function (Event $event): void {
                Yii::createObject(['class' => RequestLog::class, 'event' => $event])->write();
            },
        ],
        'urlManager' => [
            'enablePrettyUrl' => true,
            'enableStrictParsing' => true,
            'showScriptName' => false,
            'rules' => require __DIR__ . '/routes.php',
        ],
    ],
];

if (YII_ENV_DEV) {
    // Any address may open the panel: development ports bind to 127.0.0.1 only (compose.yaml),
    // and requests reach PHP from nginx's container address.
    $config['bootstrap'][] = 'debug';
    $config['modules']['debug'] = [
        'class' => DebugModule::class,
        'allowedIPs' => ['*'],
    ];
}

return $config;
