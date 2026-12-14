<?php

declare(strict_types=1);

use common\core\helpers\Env;
use yii\debug\Module as DebugModule;
use yii\gii\Module as GiiModule;
use yii\web\JsonParser;
use yii\web\JsonResponseFormatter;
use yii\web\Response;

// Docker's networks: requests reach PHP from nginx's address, never 127.0.0.1. The ports only
// bind to the host's loopback (compose.yaml), so these never include the outside world.
$devAllowedIps = Env::list('DEV_ALLOWED_IPS', '127.0.0.1,::1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16');

$config = [
    'id' => 'app-api',
    'basePath' => dirname(__DIR__),
    'controllerNamespace' => 'api\controllers',
    'bootstrap' => ['log'],
    'components' => [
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
            ],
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
    $config['modules']['gii'] = [
        'class' => GiiModule::class,
        'allowedIPs' => $devAllowedIps,
    ];
}

return $config;
