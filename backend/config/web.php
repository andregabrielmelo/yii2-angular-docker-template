<?php

declare(strict_types=1);

use app\core\auth\Jwt;
use app\core\behaviors\RequestLoggerBehavior;
use app\core\web\ErrorHandler;
use app\domain\users\models\User;
use app\modules\v1\Module;
use yii\caching\ApcCache;
use yii\debug\Module as DebugModule;
use yii\web\JsonParser;
use yii\web\Response;

$config = [
    'id' => 'app-api',
    // @app is src/, where the classes are: Yii finds migrations, commands and Gii's output by
    // their namespace through it (ADR 005). vendorPath and runtimePath are in common.php.
    'basePath' => __DIR__ . '/../src',
    'modules' => [
        'v1' => [
            'class' => Module::class,
        ],
    ],
    'components' => [
        // In memory, shared by the FPM workers of one api container (ADR 016). Rate-limit
        // allowances are written here on every signed-in request; RBAC and the schema cache read it.
        'cache' => [
            'class' => ApcCache::class,
            'useApcu' => true,
        ],
        'errorHandler' => [
            'class' => ErrorHandler::class,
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
            // The API reads no cookie, and a bearer-token API has no CSRF to check.
            'enableCookieValidation' => false,
            'enableCsrfValidation' => false,
            'parsers' => [
                'application/json' => JsonParser::class,
            ],
        ],
        'response' => [
            'class' => Response::class,
            'format' => Response::FORMAT_JSON,
            // One log line per request, and the X-Request-ID header.
            'as ' . RequestLoggerBehavior::NAME => RequestLoggerBehavior::class,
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
