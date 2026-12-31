<?php

declare(strict_types=1);

/*
 * The application the tests run (tests/Support/TestCase): config/test.php, plus test-only
 * endpoints (tests/Support/App) and a mailer that keeps what it sends (TestMailer).
 */

use tests\Support\App\TestErrorsController;
use tests\Support\App\TestFlagsController;
use tests\Support\App\TestItemsController;
use tests\Support\TestMailer;
use yii\helpers\ArrayHelper;
use yii\rest\UrlRule;

return ArrayHelper::merge(
    require __DIR__ . '/../../config/test.php',
    [
        'controllerMap' => [
            'test-items' => TestItemsController::class,
            'test-flags' => TestFlagsController::class,
            'test-errors' => TestErrorsController::class,
        ],
        'components' => [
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
