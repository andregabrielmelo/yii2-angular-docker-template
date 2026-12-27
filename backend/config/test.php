<?php

declare(strict_types=1);

/*
 * The API's configuration for the tests: common.php and web.php on the test database, with a
 * cache and RBAC data that never outlive a test, and emails written to files.
 */

use yii\caching\ArrayCache;
use yii\helpers\ArrayHelper;

$common = require __DIR__ . '/common.php';
$web = require __DIR__ . '/web.php';

$config = ArrayHelper::merge($web, [
    'id' => 'app-tests',
    'components' => [
        'db' => require __DIR__ . '/test_db.php',
        'request' => [
            'hostInfo' => 'http://localhost',
        ],
        // Per test: rate limit counts and RBAC data never leak from one test to the next.
        'cache' => [
            'class' => ArrayCache::class,
        ],
        'authManager' => [
            'cache' => null,
        ],
        'mailer' => [
            'useFileTransport' => true,
        ],
    ],
]);

return ArrayHelper::merge($common, $config);
