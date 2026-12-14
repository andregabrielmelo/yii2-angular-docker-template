<?php

declare(strict_types=1);

use common\core\db\ActiveQuery;
use common\core\db\ActiveRecord;
use yii\gii\generators\model\Generator as ModelGenerator;
use yii\gii\Module as GiiModule;

/*
 * Gii, in development only (api/config/main.php, console/config/main.php). Its model generator
 * writes models that extend the core base classes (common\core\db\ActiveRecord's conventions):
 *   ./yii gii/model --tableName=project --modelClass=Project --ns='common\domain\projects'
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
            'ns' => 'common\\domain',
            'baseClass' => ActiveRecord::class,
            'queryNs' => 'common\\domain',
            'queryBaseClass' => ActiveQuery::class,
            'singularize' => true,
            'useClassConstant' => true,
        ],
    ],
];
