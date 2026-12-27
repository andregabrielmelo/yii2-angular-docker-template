<?php

declare(strict_types=1);

namespace app\core\helpers;

use app\core\db\ActiveRecord;

/**
 * What a model shows clients: the names in its fields() and extraFields(), for the allowlists of
 * `fields` and `expand` (SearchModel).
 */
final class ActiveRecordHelper
{
    /**
     * The names in the model's fields().
     *
     * @param class-string<ActiveRecord> $class
     *
     * @return list<string>
     */
    public static function fieldNames(string $class): array
    {
        // Yii's default fields() lists only the attributes that are set: set all of them.
        $model = new $class();
        foreach ($model->attributes() as $attribute) {
            $model->setAttribute($attribute, null);
        }

        return self::namesOf($model->fields());
    }

    /**
     * The names in the model's extraFields().
     *
     * @param class-string<ActiveRecord> $class
     *
     * @return list<string>
     */
    public static function expandNames(string $class): array
    {
        return self::namesOf(new $class()->extraFields());
    }

    /**
     * @param array<int|string, mixed> $definitions fields() or extraFields(): `'name'` or `'name' => definition`
     *
     * @return list<string>
     */
    private static function namesOf(array $definitions): array
    {
        $names = [];
        foreach ($definitions as $key => $value) {
            $names[] = is_int($key) ? (string) $value : $key;
        }

        return $names;
    }
}
