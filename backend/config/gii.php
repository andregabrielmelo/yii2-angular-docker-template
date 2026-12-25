<?php

declare(strict_types=1);

use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use yii\gii\generators\model\Generator as ModelGenerator;
use yii\gii\Module as GiiModule;

/*
 * Gii, in development only (config/web.php, config/console.php). Its model generator
 * writes models that extend the core base classes (app\core\db\ActiveRecord's conventions):
 *   ./yii gii/model --tableName=project --modelClass=Project --ns='app\core\models'
 * or the "Model Generator" form at http://localhost:8080/gii.
 *
 * @param list<string> $allowedIps who may open the web form
 * @return array<string, mixed>
 */
return static fn(array $allowedIps = []): array => [
    'class' => GiiModule::class,
    'allowedIPs' => $allowedIps,
    'generators' => [
        'model' => [
            'class' => ModelGenerator::class,
            'ns' => 'app\\core\\models',
            'baseClass' => ActiveRecord::class,
            'queryNs' => 'app\\core\\models',
            'queryBaseClass' => ActiveQuery::class,
            'singularize' => true,
            'useClassConstant' => true,
        ],
    ],
];
