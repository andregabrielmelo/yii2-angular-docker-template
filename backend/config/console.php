<?php

declare(strict_types=1);

use yii\caching\ArrayCache;
use yii\console\controllers\MigrateController;

return [
    'id' => 'app-console',
    // @app is src/, where the classes are: Yii finds migrations, commands and Gii's output by
    // their namespace through it (ADR 005). vendorPath and runtimePath are in common.php.
    'basePath' => __DIR__ . '/../src',
    'controllerNamespace' => 'app\commands',
    'components' => [
        // APCu is off in the CLI, and a command's memory isn't the FPM pool's anyway: the console
        // caches only for the command's run. After rbac/sync outside a deploy, restart api so its
        // APCu cache drops the old RBAC data (ADR 016).
        'cache' => [
            'class' => ArrayCache::class,
        ],
    ],
    'controllerMap' => [
        'migrate' => [
            'class' => MigrateController::class,
            // migrationPath must be null, or the files in @app/migrations are found a second
            // time as migrations without a namespace (Yii matches their names case-insensitively).
            'migrationPath' => null,
            'migrationNamespaces' => ['app\migrations'],
            // Strict types, final classes on app\core\db\Migration (resources/templates/migration). Every
            // generator is listed: the config replaces Yii's list, it doesn't merge into it.
            'templateFile' => '@resources/templates/migration/migration.php',
            'generatorTemplateFiles' => [
                'create_table' => '@resources/templates/migration/createTable.php',
                'drop_table' => '@yii/views/dropTableMigration.php',
                'add_column' => '@yii/views/addColumnMigration.php',
                'drop_column' => '@yii/views/dropColumnMigration.php',
                'create_junction' => '@yii/views/createJunctionMigration.php',
            ],
        ],
    ],
];
