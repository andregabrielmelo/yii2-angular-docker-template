<?php

declare(strict_types=1);

use app\core\auth\RefreshCookie;
use app\core\web\RequestLogBehavior;
use app\core\web\ResponseHandler;
use app\domain\users\User;
use app\modules\auth\Module as AuthModule;
use app\modules\users\Module as UsersModule;
use yii\debug\Module as DebugModule;
use yii\filters\ContentNegotiator;
use yii\web\JsonParser;
use yii\web\JsonResponseFormatter;
use yii\web\Response;

// Docker's networks: requests reach PHP from nginx's address, never 127.0.0.1. The ports only
// bind to the host's loopback (compose.yaml), so these never include the outside world.
$params = require __DIR__ . '/params.php';

$devAllowedIps = array_values(array_filter(
    array_map(trim(...), explode(',', env('DEV_ALLOWED_IPS') ?? '127.0.0.1,::1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16')),
    static fn(string $ip): bool => $ip !== '',
));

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
            'secure' => filter_var(env('AUTH_COOKIE_SECURE') ?? '1', FILTER_VALIDATE_BOOL),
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
            'format' => Response::FORMAT_JSON,
            'charset' => 'UTF-8',
            'formatters' => [
                Response::FORMAT_JSON => [
                    'class' => JsonResponseFormatter::class,
                    'encodeOptions' => JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION,
                ],
                ResponseHandler::FORMAT => [
                    'class' => JsonResponseFormatter::class,
                    'contentType' => 'application/problem+json; charset=UTF-8',
                    'encodeOptions' => JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                ],
            ],
            // Every error as problem details; X-Request-ID and a log line for every request.
            'as responseHandler' => ResponseHandler::class,
            'as requestLog' => RequestLogBehavior::class,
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
    $config['bootstrap'][] = 'debug';
    $config['modules']['debug'] = [
        'class' => DebugModule::class,
        'allowedIPs' => $devAllowedIps,
    ];
    $config['bootstrap'][] = 'gii';
    // The API reference (Scalar) and the live OpenAPI description: app\controllers\DocsController.
    $config['components']['urlManager']['rules']['GET,HEAD api/docs'] = 'docs/index';
    $config['components']['urlManager']['rules']['GET,HEAD api/docs/openapi.json'] = 'docs/spec';

    // Models that extend the core base classes (config/gii.php).
    $config['modules']['gii'] = (require __DIR__ . '/gii.php')($devAllowedIps);
}

return $config;
