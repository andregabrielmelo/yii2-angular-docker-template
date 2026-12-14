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
            // Strict types, final classes on common\core\db\Migration (console/views/migrations).
            'templateFile' => '@console/views/migrations/migration.php',
            'generatorTemplateFiles' => [
                'create_table' => '@console/views/migrations/createTable.php',
                'drop_table' => '@yii/views/dropTableMigration.php',
                'add_column' => '@yii/views/addColumnMigration.php',
                'drop_column' => '@yii/views/dropColumnMigration.php',
                'create_junction' => '@yii/views/createJunctionMigration.php',
            ],
        ],
    ],
];

if (YII_ENV_DEV) {
    // ./yii gii/model --tableName=project --modelClass=Project --ns='common\domain\projects'
    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = (require __DIR__ . '/../../common/config/gii.php')();
}

if (YII_ENV_TEST) {
    // The tables the tests' own models use (tests/Support/Migrations).
    $config['aliases']['@tests'] = dirname(__DIR__, 2) . '/tests';
    $config['controllerMap']['migrate']['migrationNamespaces'][] = 'tests\\Support\\Migrations';
}

return $config;
