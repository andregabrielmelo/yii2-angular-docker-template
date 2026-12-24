<?php

declare(strict_types=1);

/*
 * The application the Unit and Functional suites run: the API's configuration on the test
 * database, plus test-only endpoints (tests/Support/App).
 */

use tests\Support\App\TestErrorsController;
use tests\Support\App\TestItemsController;
use yii\caching\ArrayCache;
use yii\helpers\ArrayHelper;
use yii\rest\UrlRule;

return ArrayHelper::merge(
    require __DIR__ . '/../../config/common.php',
    require __DIR__ . '/../../config/web.php',
    [
        'id' => 'app-test',
        'controllerMap' => [
            'test-items' => TestItemsController::class,
            'test-errors' => TestErrorsController::class,
        ],
        'components' => [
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
            'log' => [
                'targets' => [
                    'errors' => ['enabled' => false],
                    'requests' => ['enabled' => false],
                ],
            ],
            'mailer' => [
                'useFileTransport' => true,
            ],
            'urlManager' => [
                'rules' => [
                    [
                        'class' => UrlRule::class,
                        'prefix' => 'api',
                        'pluralize' => false,
                        'controller' => ['test-items' => 'test-items'],
                        'extraPatterns' => ['POST {id}/clone' => 'clone'],
                    ],
                    'GET api/test-errors/<action:[\w-]+>' => 'test-errors/<action>',
                    'POST api/test-errors/<action:[\w-]+>' => 'test-errors/<action>',
                ],
            ],
        ],
    ],
);
