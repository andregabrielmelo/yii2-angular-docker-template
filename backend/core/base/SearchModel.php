<?php

declare(strict_types=1);

namespace app\core\base;

use app\core\db\ActiveRecord;
use app\core\exceptions\ValidationException;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\Model;
use yii\data\ActiveDataProvider;

/**
 * The query behind a list endpoint, built from the request's query parameters:
 *
 * - `q`: free-text search, defined by applySearch() (unaccentLike() searches ignoring case and
 *   accents);
 * - filters: the subclass's own attributes and rules, applied in applyFilters();
 * - `fields` and `expand`: checked against the model's fields() and extraFields() (an unknown
 *   name is a 422, not silently ignored), and `expand`ed relations are eager-loaded.
 *
 * Soft-deleted rows are left out, unless the subclass sets $deletedFilter: then `deleted=only` lists
 * just them and `deleted=with` lists every row. Pagination and sorting are the controller's (ActiveController).
 *
 * @template T of ActiveRecord
 *
 * @property-read string[] $allowedFieldNames
 * @property-read ActiveRecord $model
 * @property-read string[] $allowedExpandNames
 */
abstract class SearchModel extends Model
{
    public ?string $fields = null;
    public ?string $expand = null;

    /**
     * @return array<int, mixed>
     */
    public function rules(): array
    {
        return [
            [['fields', 'expand'], 'string', 'max' => 1000],

            [['fields'], 'validateFields', 'params' => ['allowed' => 'fieldNames']],

            [['expand'], 'validateExpand', 'params' => ['allowed' => 'expandNames']],
        ];
    }

    /**
     * @param array<array-key, mixed> $params the request's query parameters
     *
     *
     * @throws ValidationException
     */
    public function search(array $params): ActiveDataProvider
    {
        $this->load($params);
        if (!$this->validate()) {
            throw new ValidationException($this->errors);
        }

        $query = $this->modelClass()::find();

        if ($this->fields !== null) {
            $query->select($this->fields);
        }

        if ($this->expand !== null) {
            $query->with($this->expand);
        }

        return new ActiveDataProvider(['query' => $query]);
    }

    /**
     * @return class-string<T>
     */
    abstract public function modelClass(): string;

    /**
     * @return list<string>
     */
    protected function getAllowedFieldNames(): array
    {
        return $this->namesOf($this->model->fields());
    }

    /**
     * @param array<int|string, mixed> $definitions fields() or extraFields()
     *
     * @return list<string>
     */
    private function namesOf(array $definitions): array
    {
        $names = [];
        foreach ($definitions as $key => $value) {
            $names[] = is_int($key) ? (string) $value : $key;
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    private function getAllowedExpandNames(): array
    {
        return $this->namesOf($this->model->extraFields());
    }

    /**
     * @return T
     * @throws InvalidConfigException
     */
    private function getModel(): ActiveRecord
    {
        $class = $this->modelClass();
        // @phpstan-ignore function.alreadyNarrowedType (a check of the subclass, at runtime)
        if (!is_a($class, ActiveRecord::class, true)) {
            throw new InvalidConfigException(static::class . '::modelClass() must return an ActiveRecord class.');
        }

        return new $class();
    }

    private function validateFieldsList(string $attribute): void
    {
        foreach (array_diff(explode(',', $this->$attribute), $this->allowedFieldNames) as $name) {
            $this->addError($attribute, Yii::t('app/error', 'Invalid field: {name}', ['name' => $name]));
        }
    }

    private function validateExpandList(string $attribute): void
    {
        foreach (array_diff(explode(',', $this->$attribute), $this->allowedExpandNames) as $name) {
            $this->addError($attribute, Yii::t('app/error', 'Invalid expand: {name}', ['name' => $name]));
        }
    }
}
