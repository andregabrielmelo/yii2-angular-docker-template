<?php

declare(strict_types=1);

namespace app\core\helpers;

use yii\db\ActiveRecord;

class ActiveRecordHelper
{
    /**
     * @param class-string<ActiveRecord> $class
     *
     * @return list<string>
     */
    public static function getActiveRecordRelations(string $class): array
    {
        $model = new $class();
        $extra = $model->extraFields();

        $relations = [];
        foreach ($extra as $key => $value) {
            if (!is_string($value)) {
                continue;
            }
            if ($model->getRelation($value, false) === null) {
                continue;
            }
            $relations[] = $value;
            if (is_string($key)) {
                $relations[] = $key;
            }
        }

        return array_values(array_unique($relations));
    }
}
