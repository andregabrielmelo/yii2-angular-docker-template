<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Dotenv\Repository\Adapter\EnvConstAdapter;
use Dotenv\Repository\Adapter\PutenvAdapter;
use Dotenv\Repository\RepositoryBuilder;

// Loaded once before the tests (phpunit.xml.dist): what the entry points do, as the test
// environment. YII_DEBUG stays off, so the tests see what production clients see (no exception
// details).

require_once __DIR__ . '/../vendor/autoload.php';

// backend/.env, when it exists (to run PHP outside Compose): a variable already set always wins.
Dotenv::create(
    RepositoryBuilder::createWithNoAdapters()->addReader(PutenvAdapter::class)->addAdapter(EnvConstAdapter::class)->immutable()->make(),
    dirname(__DIR__),
)->safeLoad();

// The tests use DB_DSN like the app, pointed at the test database: config/ never chooses, and
// the suites can't reach the development one.
$testDsn = env('DB_TEST_DSN');
putenv("DB_DSN=$testDsn");
$_ENV['DB_DSN'] = $testDsn;

define('YII_ENV', 'test');
define('YII_DEBUG', false);
// PHPUnit handles errors: ApiTestCase hands HTTP exceptions to the error handler itself.
define('YII_ENABLE_ERROR_HANDLER', false);

require_once __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';
