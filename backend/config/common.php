<?php

declare(strict_types=1);

/*
 * Configuration shared by the API and the console. Every setting that differs between
 * environments comes from an environment variable (app\core\helpers\Env); there are no
 * *-local.php files to copy.
 */

use app\core\auth\JwtIssuer;
use app\core\auth\RefreshTokenService;
use app\core\components\RequestId;
use app\core\helpers\Env;
use app\core\log\JsonStreamTarget;
use app\core\rbac\DefaultRoleManager;
use app\core\web\RequestLogBehavior;
use app\domain\users\Role;
use app\domain\users\UserService;
use yii\base\InvalidConfigException;
use yii\caching\FileCache;
use yii\db\Connection;
use yii\i18n\PhpMessageSource;
use yii\symfonymailer\Mailer;

$jwtSecret = Env::string('JWT_SECRET');
if (YII_ENV_PROD && str_contains($jwtSecret, 'development-only')) {
    // compose.yaml's default, copied to a server: anyone with this repository could sign tokens.
    throw new InvalidConfigException('JWT_SECRET is the development default: set your own (openssl rand -base64 48).');
}

return [
    'name' => Env::string('APP_NAME', 'App'),
    'language' => 'en-US',
    'sourceLanguage' => 'en-US',
    'timeZone' => 'UTC',
    'vendorPath' => __DIR__ . '/../vendor',
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm' => '@vendor/npm-asset',
    ],
    'container' => [
        'singletons' => [
            UserService::class => [
                // Email links point to the frontend.
                'appUrl' => rtrim(Env::string('APP_URL', 'http://localhost:4200'), '/'),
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
            'issuer' => Env::string('JWT_ISSUER', 'app'),
            'audience' => Env::string('JWT_AUDIENCE', 'app'),
            'ttl' => Env::int('ACCESS_TOKEN_TTL', 900),
        ],
        'refreshTokens' => [
            'class' => RefreshTokenService::class,
            'ttl' => Env::int('REFRESH_TOKEN_TTL', 1_209_600),
            'maxTtl' => Env::int('REFRESH_TOKEN_MAX_TTL', 2_592_000),
        ],
        // Roles and permissions: app\domain\users\Role and Permission, synced by ./yii rbac/sync.
        // Every role is a default role that RoleRule grants by the user's role column (ADR 014).
        'authManager' => [
            'class' => DefaultRoleManager::class,
            'defaultRoles' => Role::values(),
            'cache' => 'cache',
        ],
        'db' => [
            'class' => Connection::class,
            'dsn' => sprintf(
                'pgsql:host=%s;port=%d;dbname=%s',
                Env::string('DB_HOST'),
                Env::int('DB_PORT', 5432),
                // The tests get a database of their own (docker/postgres/initdb creates it).
                YII_ENV_TEST ? Env::string('DB_TEST_NAME') : Env::string('DB_NAME'),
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
            'viewPath' => '@app/mail',
            // smtp://mailpit:1025 in development; null://null discards everything.
            'transport' => ['dsn' => Env::string('MAILER_DSN', 'null://null')],
        ],
        'requestId' => [
            'class' => RequestId::class,
        ],
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            // JSON lines on stderr, collected by Docker (docker compose logs api).
            'targets' => [
                'errors' => [
                    'class' => JsonStreamTarget::class,
                    'levels' => ['error', 'warning'],
                    // Client errors (404, 422, ...) are the client's; the request log has them.
                    'except' => ['yii\\web\\HttpException:4*'],
                ],
                'requests' => [
                    'class' => JsonStreamTarget::class,
                    'levels' => ['info'],
                    'categories' => [RequestLogBehavior::CATEGORY],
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
