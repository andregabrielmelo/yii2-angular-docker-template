<?php

declare(strict_types=1);

use app\core\auth\Jwt;
use app\core\models\User;
use app\core\web\ErrorHandler;
use app\modules\v1\Module;
use yii\debug\Module as DebugModule;
use yii\web\JsonParser;
use yii\web\Response;

$config = [
    'id' => 'app-api',
    'basePath' => dirname(__DIR__),
    'modules' => [
        'v1' => [
            'class' => Module::class,
        ],
    ],
    'components' => [
        'errorHandler' => [
            'class' => ErrorHandler::class,
            'errorAction' => 'site/error',
        ],
        'user' => [
            'identityClass' => User::class,
            'enableSession' => false,
            'loginUrl' => null,
        ],
        'jwt' => [
            'class' => Jwt::class,
            'secret' => env('JWT_SECRET'),
            'issuer' => env('JWT_ISSUER'),
            'audience' => env('JWT_AUDIENCE'),
            'ttl' => (int) env('ACCESS_TOKEN_TTL'),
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
        ],
        'formatter' => [
            'dateFormat' => 'yyyy-MM-dd',
            'datetimeFormat' => 'yyyy-MM-dd HH:mm:ss',
            'currencyCode' => 'USD',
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
