<?php

declare(strict_types=1);

/*
 * Configuration shared by the API and the console. Every setting that differs between
 * environments comes from an environment variable, read with env() (GlobalFunctions.php), which
 * fails when one isn't set; there are no *-local.php files to copy.
 */

use app\core\auth\AuthorizationServiceInterface;
use app\core\auth\JwtIssuer;
use app\core\auth\RbacAuthorizationService;
use app\core\auth\RefreshTokenService;
use app\core\components\RequestId;
use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use app\core\log\FileTarget;
use app\core\log\PsrLogger;
use app\core\openapi\OpenApiSpecificationBuilder;
use app\core\openapi\SpecificationBuilderInterface;
use app\core\services\UserService;
use app\core\web\RequestLog;
use yii\base\InvalidConfigException;
use yii\caching\FileCache;
use yii\db\Connection;
use yii\di\Instance;
use yii\gii\generators\model\Generator as ModelGenerator;
use yii\gii\Module as GiiModule;
use yii\i18n\PhpMessageSource;
use yii\rbac\DbManager;
use yii\rbac\ManagerInterface;
use yii\symfonymailer\Mailer;

$jwtSecret = env('JWT_SECRET');
if (YII_ENV_PROD && str_contains($jwtSecret, 'development-only')) {
    // compose.yaml's default, copied to a server: anyone with this repository could sign tokens.
    throw new InvalidConfigException('JWT_SECRET is the development default: set your own (openssl rand -base64 48).');
}

$config = [
    'name' => env('APP_NAME'),
    'language' => 'en-US',
    'sourceLanguage' => 'en-US',
    'timeZone' => 'UTC',
    'vendorPath' => __DIR__ . '/../vendor',
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm' => '@vendor/npm-asset',
    ],
    'container' => [
        'definitions' => [
            // The current application's authManager, for constructors that ask for the RBAC manager
            // (not a singleton: the tests start a new application per test).
            ManagerInterface::class => static fn(): ManagerInterface => Instance::ensure('authManager', ManagerInterface::class),
            AuthorizationServiceInterface::class => RbacAuthorizationService::class,
            // The API's description, from swagger-php; its messages go under their own log category
            // (warnings and errors reach the log files).
            SpecificationBuilderInterface::class => static fn(): OpenApiSpecificationBuilder => new OpenApiSpecificationBuilder(
                new PsrLogger(OpenApiSpecificationBuilder::LOG_CATEGORY),
            ),
        ],
        'singletons' => [
            // One instance, injected by type and also served as the `refreshTokens` component.
            RefreshTokenService::class => [
                'ttl' => (int) env('REFRESH_TOKEN_TTL'),
                'maxTtl' => (int) env('REFRESH_TOKEN_MAX_TTL'),
            ],
            UserService::class => [
                // Email links point to the frontend.
                'appUrl' => rtrim(env('APP_URL'), '/'),
            ],
        ],
    ],
    'components' => [
        'cache' => [
            'class' => FileCache::class,
        ],
        // Access tokens (JWT). JWT_SECRET is required: at least 32 bytes, `openssl rand -base64 48`.
        'jwt' => [
            'class' => JwtIssuer::class,
            'secret' => $jwtSecret,
            'issuer' => env('JWT_ISSUER'),
            'audience' => env('JWT_AUDIENCE'),
            'ttl' => (int) env('ACCESS_TOKEN_TTL'),
        ],
        // The container's singleton (above), so Instance::ensure('refreshTokens') and injection share it.
        'refreshTokens' => RefreshTokenService::class,
        // Roles and permissions: app\domain\users\Role and Permission, synced by ./yii rbac/sync.
        'authManager' => [
            'class' => DbManager::class,
            'cache' => 'cache',
        ],
        'db' => [
            'class' => Connection::class,
            // pgsql:host=db;port=5432;dbname=app. The tests get a database of their own
            // (docker/postgres/initdb creates it).
            'dsn' => YII_ENV_TEST ? env('DB_TEST_DSN') : env('DB_DSN'),
            'username' => env('DB_USER'),
            'password' => env('DB_PASSWORD'),
            'charset' => 'utf8',
            'enableSchemaCache' => YII_ENV_PROD,
            'schemaCacheDuration' => 3600,
            'schemaCache' => 'cache',
        ],
        'mailer' => [
            'class' => Mailer::class,
            'viewPath' => '@app/mail',
            // smtp://mailpit:1025 in development; null://null discards everything.
            'transport' => ['dsn' => env('MAILER_DSN')],
        ],
        'requestId' => [
            'class' => RequestId::class,
        ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            // One file a day per kind (runtime/logs/<kind>/<yyyymmdd>_app.log; a volume in production).
            // Errors and warnings add the query string ($_GET: list parameters only); no other
            // request variable, since cookies hold the refresh token. Client errors (404, 422, ...)
            // are the client's; the request log has them.
            'targets' => [
                'errorFile' => [
                    'class' => FileTarget::class,
                    'levels' => ['error'],
                    'except' => ['yii\\web\\HttpException:4*'],
                    'logVars' => ['_GET'],
                    'logFile' => '@runtime/logs/error/app.log',
                    'enableDatePrefix' => true,
                ],
                'warningFile' => [
                    'class' => FileTarget::class,
                    'levels' => ['warning'],
                    'except' => ['yii\\web\\HttpException:4*'],
                    'logVars' => ['_GET'],
                    'logFile' => '@runtime/logs/warning/app.log',
                    'enableDatePrefix' => true,
                ],
                'requestFile' => [
                    'class' => FileTarget::class,
                    'levels' => ['info'],
                    'categories' => [RequestLog::CATEGORY],
                    'logVars' => [],
                    'maxFileSize' => 1024,
                    'logFile' => '@runtime/logs/request/app.log',
                    'enableDatePrefix' => true,
                ],
                // Warnings logged under the `debug` category: Yii::warning($message, 'debug').
                'debugFile' => [
                    'class' => FileTarget::class,
                    'levels' => ['warning'],
                    'categories' => ['debug'],
                    'logVars' => [],
                    'maxFileSize' => 1024,
                    'logFile' => '@runtime/logs/debug/app.log',
                    'enableDatePrefix' => true,
                ],
            ],
        ],
        'i18n' => [
            'translations' => [
                // app: texts the API returns; app/error: error messages. English is the source.
                'app*' => [
                    'class' => PhpMessageSource::class,
                    'basePath' => '@app/core/messages',
                    'sourceLanguage' => 'en-US',
                    'fileMap' => [
                        'app' => 'app.php',
                        'app/error' => 'error.php',
                    ],
                ],
            ],
        ],
    ],
    'params' => require __DIR__ . '/params.php',
];

if (YII_ENV_DEV) {
    // Gii, for the console (./yii gii/model --tableName=project --modelClass=Project --ns='app\core\models')
    // and the web form (http://localhost:8080/gii). Its models extend the core base classes.
    // Any address may open the form: development ports bind to 127.0.0.1 only (compose.yaml).
    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => GiiModule::class,
        'allowedIPs' => ['*'],
        'generators' => [
            'model' => [
                'class' => ModelGenerator::class,
                'ns' => 'app\\core\\models',
                'baseClass' => ActiveRecord::class,
                'queryNs' => 'app\\core\\models',
                'queryBaseClass' => ActiveQuery::class,
                'singularize' => true,
                'useClassConstant' => true,
            ],
        ],
    ];
}

return $config;
