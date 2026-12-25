<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Dotenv\Repository\Adapter\EnvConstAdapter;
use Dotenv\Repository\Adapter\PutenvAdapter;
use Dotenv\Repository\RepositoryBuilder;

// Loaded once before the suites: what the entry points do, as the test environment.
// YII_DEBUG stays off, so the tests see what production clients see (no exception details).

require_once __DIR__ . '/../vendor/autoload.php';

// backend/.env, when it exists (to run PHP outside Compose): a variable already set always wins.
Dotenv::create(
    RepositoryBuilder::createWithNoAdapters()->addReader(PutenvAdapter::class)->addAdapter(EnvConstAdapter::class)->immutable()->make(),
    dirname(__DIR__),
)->safeLoad();

define('YII_ENV', 'test');
define('YII_DEBUG', false);

require_once __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';
