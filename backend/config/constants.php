<?php

declare(strict_types=1);

/*
 * Loads backend/.env, then sets YII_DEBUG and YII_ENV from the environment. Required by every
 * entry point after Composer's autoloader and before Yii.php, which would otherwise default them.
 *
 * backend/.env is optional (copy .env.example) and never overrides a variable that is already
 * set, so Compose and the server always win; the images don't contain it. It's written to $_ENV
 * only, which env() reads, never with putenv(), which isn't thread-safe.
 *
 * Without the variables the app runs as production: no debug output, no development modules.
 */

use Dotenv\Dotenv;
use Dotenv\Repository\Adapter\EnvConstAdapter;
use Dotenv\Repository\Adapter\PutenvAdapter;
use Dotenv\Repository\RepositoryBuilder;

$repository = RepositoryBuilder::createWithNoAdapters()
    ->addReader(PutenvAdapter::class)
    ->addAdapter(EnvConstAdapter::class)
    ->immutable()
    ->make();
Dotenv::create($repository, dirname(__DIR__))->safeLoad();
unset($repository);

if (!defined('YII_DEBUG')) {
    define('YII_DEBUG', filter_var(env('YII_DEBUG') ?? '0', FILTER_VALIDATE_BOOL));
}
if (!defined('YII_ENV')) {
    define('YII_ENV', env('YII_ENV') ?? 'prod');
}
