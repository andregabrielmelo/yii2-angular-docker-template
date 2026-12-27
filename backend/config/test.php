<?php

declare(strict_types=1);

/*
 * The API's configuration for the tests: common.php and web.php, with a cache and RBAC data
 * that never outlive a test. The database is DB_DSN, which tests/_bootstrap.php points at the
 * test database.
 */

use yii\caching\ArrayCache;
use yii\helpers\ArrayHelper;
use yii\helpers\ReplaceArrayValue;

$common = require __DIR__ . '/common.php';
$web = require __DIR__ . '/web.php';

return ArrayHelper::merge($common, $web, [
    'id' => 'app-tests',
    'components' => [
        'request' => [
            'hostInfo' => 'http://localhost',
        ],
        // Per test: rate limit counts and RBAC data never leak from one test to the next.
        // Replaced, not merged: ApcCache's options don't apply to ArrayCache.
        'cache' => new ReplaceArrayValue([
            'class' => ArrayCache::class,
        ]),
        'authManager' => [
            'cache' => null,
        ],
    ],
]);
