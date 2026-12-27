<?php

declare(strict_types=1);

/*
 * The test database: common.php's connection on DB_TEST_DSN (docker/postgres/initdb creates
 * <DB_NAME>_test). Used by config/test.php and tests/bin/yii, so the suites and their migrations
 * never touch the development database.
 */

$common = require __DIR__ . '/common.php';

return [
    ...$common['components']['db'],
    'dsn' => env('DB_TEST_DSN'),
];
