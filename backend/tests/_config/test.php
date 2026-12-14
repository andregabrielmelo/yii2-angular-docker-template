<?php

declare(strict_types=1);

/*
 * The application the Unit and Functional suites run: the API's configuration on the test
 * database, plus test-only users, permissions and endpoints (tests/Support/App).
 */

use tests\Support\App\TestAccessChecker;
use tests\Support\App\TestErrorsController;
use tests\Support\App\TestIdentity;
use tests\Support\App\TestItemsController;
use yii\helpers\ArrayHelper;
use yii\rest\UrlRule;
use yii\web\User;

return ArrayHelper::merge(
    require __DIR__ . '/../../common/config/main.php',
    require __DIR__ . '/../../api/config/main.php',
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
            'user' => [
                'class' => User::class,
                'identityClass' => TestIdentity::class,
                'enableSession' => false,
                'loginUrl' => null,
                'accessChecker' => TestAccessChecker::class,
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
                    ],
                    'GET api/test-errors/<action:[\w-]+>' => 'test-errors/<action>',
                    'POST api/test-errors/<action:[\w-]+>' => 'test-errors/<action>',
                ],
            ],
        ],
    ],
);
