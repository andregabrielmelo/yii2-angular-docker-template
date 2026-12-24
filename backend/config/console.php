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
            // Namespaced migrations (M<yymmddhhmmss><Name>), autoloaded like any class:
            // ./yii migrate/create 'app\migrations\CreatePostTable'
            'migrationPath' => null,
            'migrationNamespaces' => ['app\migrations'],
            'migrationTable' => '{{%migration}}',
            // Strict types, final classes on app\core\db\Migration (migrations/templates).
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

if (YII_ENV_DEV) {
    // ./yii gii/model --tableName=project --modelClass=Project --ns='app\domain\projects'
    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = (require __DIR__ . '/gii.php')();
}

if (YII_ENV_TEST) {
    // The tables the tests' own models use (tests/Support/Migrations).
    $config['aliases']['@tests'] = __DIR__ . '/../tests';
    $config['controllerMap']['migrate']['migrationNamespaces'][] = 'tests\\Support\\Migrations';
}

return $config;
