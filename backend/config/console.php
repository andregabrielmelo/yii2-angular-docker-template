<?php

declare(strict_types=1);

use yii\caching\ArrayCache;
use yii\console\controllers\MigrateController;
use yii\helpers\ReplaceArrayValue;

return [
    'id' => 'app-console',
    'basePath' => dirname(__DIR__),
    'controllerNamespace' => 'app\commands',
    'components' => [
        // APCu is off in the CLI, and a command's memory isn't the FPM pool's anyway: the console
        // caches only for the command's run. After rbac/sync outside a deploy, restart api so its
        // APCu cache drops the old RBAC data (ADR 019).
        // Replaced, not merged: ApcCache's options don't apply to ArrayCache.
        'cache' => new ReplaceArrayValue([
            'class' => ArrayCache::class,
        ]),
    ],
    'controllerMap' => [
        'migrate' => [
            'class' => MigrateController::class,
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
