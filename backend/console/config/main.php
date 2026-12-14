<?php

declare(strict_types=1);

use yii\console\controllers\MigrateController;

$config = [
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

if (YII_ENV_TEST) {
    // The tables the tests' own models use (tests/Support/Migrations).
    $config['aliases']['@tests'] = dirname(__DIR__, 2) . '/tests';
    $config['controllerMap']['migrate']['migrationNamespaces'][] = 'tests\\Support\\Migrations';
}

return $config;
