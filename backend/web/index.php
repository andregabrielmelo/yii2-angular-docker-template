<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Dotenv\Repository\Adapter\EnvConstAdapter;
use Dotenv\Repository\Adapter\PutenvAdapter;
use Dotenv\Repository\RepositoryBuilder;
use yii\helpers\ArrayHelper;
use yii\web\Application;

require __DIR__ . '/../vendor/autoload.php';

// backend/.env, when it exists (to run PHP outside Compose): a variable already set always wins,
// and it's written to $_ENV only, which env() reads (putenv() isn't thread-safe).
Dotenv::create(
    RepositoryBuilder::createWithNoAdapters()->addReader(PutenvAdapter::class)->addAdapter(EnvConstAdapter::class)->immutable()->make(),
    dirname(__DIR__),
)->safeLoad();

define('YII_DEBUG', filter_var(env('YII_DEBUG'), FILTER_VALIDATE_BOOL));
define('YII_ENV', env('YII_ENV'));

require __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';

$config = ArrayHelper::merge(
    require __DIR__ . '/../config/common.php',
    require __DIR__ . '/../config/web.php',
);

new Application($config)->run();
