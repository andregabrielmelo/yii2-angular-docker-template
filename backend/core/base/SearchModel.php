<?php

declare(strict_types=1);

namespace app\core\base;

use app\core\db\ActiveRecord;
use app\core\exceptions\ValidationException;
use app\core\helpers\ActiveRecordHelper;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * The query behind a list endpoint, built from the request's query parameters:
 *
 * - `q`: free-text search, ignoring case, over the columns searchColumns() names;
 * - `fields` and `expand`: comma lists (`fields=id,name&expand=roles`), checked against the
 *   model's fields() and extraFields() (an unknown name is a 422, not silently ignored). The
 *   query selects the requested columns, and always the primary key (relations and getters need
 *   it); `expand`ed relations are eager-loaded. The serializer picks the fields to show.
 *
 * Filters are the subclass's: declare their attributes and rules, override search(), and add
 * their conditions to parent::search()'s query, with columns qualified by the table name.
 * Soft-deleted rows are left out. Pagination and sorting are the controller's (ActiveController).
 *
 * @template T of ActiveRecord
 *
 * @property-read T $model
 */
abstract class SearchModel extends Model
{
    public ?string $q = null;

    /** @var list<string>|string|null A comma list in the query string; the names once validated. */
    public array|string|null $fields = null;

    /** @var list<string>|string|null A comma list in the query string; the names once validated. */
    public array|string|null $expand = null;

    /**
     * @return array<int, mixed>
     */
    public function rules(): array
    {
        return [
            [['q'], 'trim'],
            [['q'], 'string', 'max' => 200],
            [['fields', 'expand'], 'string', 'max' => 1000],
            [['fields', 'expand'], 'filter', 'filter' => $this->splitNames(...)],
            [['fields'], 'validateFields'],
            [['expand'], 'validateExpand'],
        ];
    }

    /**
     * @param array<array-key, mixed> $params the request's query parameters
     *
     * @throws ValidationException
     * @throws InvalidConfigException
     */
    public function search(array $params): ActiveDataProvider
    {
        $model = $this->model;
        $this->load($params, '');
        if (!$this->validate()) {
            throw new ValidationException($this->errors);
        }

        $query = $this->modelClass()::find()->notDeleted();
        $tableName = $model::tableName();

        if ($this->fields !== null) {
            $query->select(array_map(static fn(string $column): string => "$tableName.$column", $this->columns($model)));
        }

        if ($this->expand !== null) {
            $query->with($this->relations($model));
        }

        if ($this->q !== null && $this->q !== '') {
            $condition = ['or'];
            foreach ($this->searchColumns() as $column) {
                $condition[] = ['ilike', "$tableName.$column", $this->q];
            }
            $query->andWhere($condition);
        }

        return new ActiveDataProvider(['query' => $query]);
    }

    /**
     * @return class-string<T>
     */
    abstract public function modelClass(): string;

    /**
     * The columns to select: the primary key, and the requested fields that are columns.
     *
     * @param T $model
     *
     * @return list<string>
     */
    private function columns(ActiveRecord $model): array
    {
        $columns = $model::primaryKey();
        foreach ((array) $this->fields as $name) {
            $root = $this->root($name);
            if ($model->hasAttribute($root)) {
                $columns[] = $root;
            }
        }

        return array_values(array_unique($columns));
    }

    /** `tags` of `tags.name`: the name on the model itself. */
    private function root(string $name): string
    {
        return explode('.', $name, 2)[0];
    }

    /**
     * The relations to eager-load: the root of each expanded name that is a relation (an extra
     * field may be a plain getter, which with() can't load).
     *
     * @param T $model
     *
     * @return list<string>
     */
    private function relations(ActiveRecord $model): array
    {
        $relations = [];
        foreach ((array) $this->expand as $name) {
            $root = $this->root($name);
            if ($model->getRelation($root, false) !== null) {
                $relations[] = $root;
            }
        }

        return array_values(array_unique($relations));
    }

    /**
     * The columns `q` searches.
     *
     * @return list<string>
     */
    abstract protected function searchColumns(): array;

    /**
     * @return T
     *
     * @throws InvalidConfigException
     */
    public function getModel(): ActiveRecord
    {
        $class = $this->modelClass();
        // @phpstan-ignore function.alreadyNarrowedType (a check of the subclass, at runtime)
        if (!is_a($class, ActiveRecord::class, true)) {
            throw new InvalidConfigException(static::class . '::modelClass() must return an ActiveRecord class.');
        }

        return new $class();
    }

    public function validateFields(): void
    {
        $this->validateNames('fields', $this->fields, ActiveRecordHelper::fieldNames($this->modelClass()));
    }

    /**
     * @param list<string>|string|null $names
     * @param list<string> $allowed
     */
    private function validateNames(string $attribute, array|string|null $names, array $allowed): void
    {
        foreach ((array) $names as $name) {
            if (!in_array($this->root($name), $allowed, true)) {
                $this->addError($attribute, Yii::t('app/error', 'Unknown name in {attribute}: {name}.', [
                    'attribute' => $attribute,
                    'name' => $name,
                ]));
            }
        }
    }

    public function validateExpand(): void
    {
        $this->validateNames('expand', $this->expand, ActiveRecordHelper::expandNames($this->modelClass()));
    }

    /**
     * A comma list as its names, null when there are none. Split as yii\rest\Serializer splits it,
     * so the names checked are the names it shows. Leaves anything that isn't a string alone (the
     * string rule has already rejected it).
     */
    private function splitNames(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }
        $names = preg_split('/\s*,\s*/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return $names === [] ? null : $names;
    }
}
