<?php

declare(strict_types=1);

/*
 * Configuration shared by the API and the console. Every setting that differs between
 * environments comes from an environment variable (common\core\helpers\Env); there are no
 * *-local.php files to copy.
 */

use common\core\helpers\Env;
use yii\caching\FileCache;
use yii\db\Connection;
use yii\log\FileTarget;
use yii\symfonymailer\Mailer;

return [
    'name' => Env::string('APP_NAME', 'App'),
    'language' => 'en-US',
    'sourceLanguage' => 'en-US',
    'timeZone' => 'UTC',
    'vendorPath' => dirname(__DIR__, 2) . '/vendor',
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm' => '@vendor/npm-asset',
    ],
    'components' => [
        'cache' => [
            'class' => FileCache::class,
        ],
        'db' => [
            'class' => Connection::class,
            'dsn' => sprintf(
                'pgsql:host=%s;port=%d;dbname=%s',
                Env::string('DB_HOST'),
                Env::int('DB_PORT', 5432),
                Env::string('DB_NAME'),
            ),
            'username' => Env::string('DB_USER'),
            'password' => Env::string('DB_PASSWORD'),
            'charset' => 'utf8',
            'enableSchemaCache' => YII_ENV_PROD,
            'schemaCacheDuration' => 3600,
            'schemaCache' => 'cache',
        ],
        'mailer' => [
            'class' => Mailer::class,
            'viewPath' => '@common/mail',
            // smtp://mailpit:1025 in development; null://null discards everything.
            'transport' => ['dsn' => Env::string('MAILER_DSN', 'null://null')],
        ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => FileTarget::class,
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
    ],
    'params' => require __DIR__ . '/params.php',
];
