<?php

declare(strict_types=1);

/*
 * The application the tests run (tests/Support/TestCase): config/common.php and config/web.php,
 * with a cache and RBAC data that never outlive a test, test-only endpoints (tests/Support/App)
 * and a mailer that keeps what it sends (TestMailer). The database is DB_DSN, which
 * tests/bootstrap.php points at the test database. Only the tests read it: the production image
 * has no test configuration.
 */

use tests\Support\App\TestErrorsController;
use tests\Support\App\TestFlagsController;
use tests\Support\App\TestItemsController;
use tests\Support\TestMailer;
use yii\caching\ArrayCache;
use yii\helpers\ArrayHelper;
use yii\helpers\ReplaceArrayValue;
use yii\rest\UrlRule;

return ArrayHelper::merge(
    require __DIR__ . '/../config/common.php',
    require __DIR__ . '/../config/web.php',
    [
        'id' => 'app-tests',
        'controllerMap' => [
            'test-items' => TestItemsController::class,
            'test-flags' => TestFlagsController::class,
            'test-errors' => TestErrorsController::class,
        ],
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
            'mailer' => [
                'class' => TestMailer::class,
            ],
            'urlManager' => [
                'rules' => [
                    [
                        'class' => UrlRule::class,
                        'prefix' => 'api',
                        'pluralize' => false,
                        'controller' => ['test-items' => 'test-items', 'test-flags' => 'test-flags'],
                    ],
                    'POST api/test-flags/<id:\d+>/restore' => 'test-flags/restore',
                    'GET api/test-errors/<action:[\w-]+>' => 'test-errors/<action>',
                    'POST api/test-errors/<action:[\w-]+>' => 'test-errors/<action>',
                ],
            ],
        ],
    ],
);
