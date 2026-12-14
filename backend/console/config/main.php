<?php

declare(strict_types=1);

use yii\console\controllers\MigrateController;

return [
    'id' => 'app-console',
    'basePath' => dirname(__DIR__),
    'controllerNamespace' => 'console\controllers',
    'bootstrap' => ['log'],
    'controllerMap' => [
        'migrate' => [
            'class' => MigrateController::class,
            // Namespaced migrations (M<yymmddhhmmss><Name>), autoloaded like any class:
            // ./yii migrate/create 'console\migrations\CreatePostTable'
            'migrationPath' => null,
            'migrationNamespaces' => ['console\migrations'],
            'migrationTable' => '{{%migration}}',
        ],
    ],
];
