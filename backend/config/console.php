<?php

declare(strict_types=1);

use yii\console\controllers\MigrateController;

$config = [
    'id' => 'app-console',
    'basePath' => dirname(__DIR__),
    'controllerNamespace' => 'app\commands',
    'bootstrap' => ['log'],
    'controllerMap' => [
        'migrate' => [
            'class' => MigrateController::class,
            // Namespaced migrations only: ./yii migrate/create 'app\migrations\CreatePostTable'.
            // migrationPath must be null, or the files in @app/migrations are found a second
            // time as migrations without a namespace (Yii matches their names case-insensitively).
            'migrationPath' => null,
            'migrationNamespaces' => ['app\migrations'],
            // Strict types, final classes on app\core\db\Migration (migrations/templates). Every
            // generator is listed: the config replaces Yii's list, it doesn't merge into it.
            'templateFile' => '@app/migrations/templates/migration.php',
            'generatorTemplateFiles' => [
                'create_table' => '@app/migrations/templates/createTable.php',
                'drop_table' => '@yii/views/dropTableMigration.php',
                'add_column' => '@yii/views/addColumnMigration.php',
                'drop_column' => '@yii/views/dropColumnMigration.php',
                'create_junction' => '@yii/views/createJunctionMigration.php',
            ],
        ],
    ],
];

if (YII_ENV_TEST) {
    // The tables the tests' own models use (tests/Support/Migrations).
    $config['aliases']['@tests'] = __DIR__ . '/../tests';
    $config['controllerMap']['migrate']['migrationNamespaces'][] = 'tests\\Support\\Migrations';
}

return $config;
