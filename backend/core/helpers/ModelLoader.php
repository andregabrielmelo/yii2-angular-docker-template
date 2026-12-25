<?php

declare(strict_types=1);

namespace app\core\helpers;

use Yii;
use yii\base\Model;
use yii\db\BaseActiveRecord;
use yii\web\BadRequestHttpException;

use function array_key_exists;
use function is_array;

/**
 * Builds models from nested request data, for endpoints that save a record with its children
 * in one request (an order and its lines):
 *
 * ```php
 * $lines = ModelLoader::listFromArray($body, OrderLine::class, 'lines', ['taxes' => LineTax::class]);
 * ```
 *
 * A key that is absent gives null (leave the relation alone); a key of the wrong type is a 400.
 */
final class ModelLoader
{
    /**
     * @template T of Model
     *
     * @param array<array-key, mixed> $data
     * @param class-string<T> $class
     *
     * @return T|null
     *
     * @throws BadRequestHttpException
     */
    public static function fromArray(array $data, string $class, string $key): ?Model
    {
        if (!array_key_exists($key, $data) || $data[$key] === null || $data[$key] === []) {
            return null;
        }
        if (!is_array($data[$key]) || array_is_list($data[$key])) {
            throw new BadRequestHttpException(Yii::t('app/error', '{key} must be an object.', ['key' => $key]));
        }

        $model = new $class();
        $model->load($data[$key], '');

        return $model;
    }

    /**
     * @template T of Model
     *
     * @param array<array-key, mixed> $data
     * @param class-string<T> $class
     * @param array<string, class-string<Model>|array{0: class-string<Model>, 1?: array<string, mixed>}> $relations
     *        child relations to load into each model: name => class, or name => [class, its relations]
     *
     * @return list<T>|null
     *
     * @throws BadRequestHttpException
     */
    public static function listFromArray(array $data, string $class, string $key, array $relations = []): ?array
    {
        if (!array_key_exists($key, $data) || $data[$key] === null) {
            return null;
        }
        $rows = $data[$key];
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new BadRequestHttpException(Yii::t('app/error', '{key} must be a list.', ['key' => $key]));
        }

        $models = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new BadRequestHttpException(Yii::t('app/error', '{key} must be a list of objects.', ['key' => $key]));
            }
            $model = new $class();
            $model->load($row, '');
            foreach ($relations as $relation => $spec) {
                [$childClass, $childRelations] = is_array($spec) ? [$spec[0], $spec[1] ?? []] : [$spec, []];
                /** @var array<string, class-string<Model>|array{0: class-string<Model>, 1?: array<string, mixed>}> $childRelations */
                $children = self::listFromArray($row, $childClass, $relation, $childRelations);
                if ($children !== null && $model instanceof BaseActiveRecord) {
                    $model->populateRelation($relation, $children);
                }
            }
            $models[] = $model;
        }

        return $models;
    }
}
