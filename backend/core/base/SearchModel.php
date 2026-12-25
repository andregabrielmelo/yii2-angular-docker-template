<?php

declare(strict_types=1);

namespace app\core\base;

use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use app\core\exceptions\ValidationException;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\Expression;

use function in_array;
use function is_int;
use function sprintf;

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
 */
abstract class SearchModel extends Model
{
    public ?string $q = null;
    /** `only` lists soft-deleted rows, `with` lists every row; needs $deletedFilter. */
    public ?string $deleted = null;
    public ?string $fields = null;
    public ?string $expand = null;

    /**
     * Whether the list accepts `deleted` (only/with). Off by default: soft-deleted rows stay
     * hidden unless a subclass, typically an admin list, opts in.
     */
    protected bool $deletedFilter = false;

    /**
     * @return class-string<T>
     */
    abstract public function modelClass(): string;

    public function formName(): string
    {
        return '';
    }

    /**
     * @return array<int, mixed>
     */
    public function rules(): array
    {
        return [
            [['q'], 'trim'],
            [['q'], 'string', 'max' => 200],
            [['fields', 'expand'], 'string', 'max' => 1000],
            [['fields'], 'validateNames', 'params' => ['allowed' => 'fieldNames']],
            [['expand'], 'validateNames', 'params' => ['allowed' => 'expandNames']],
            [['deleted'], 'in', 'range' => ['only', 'with'], 'when' => fn(): bool => $this->deletedFilter],
            [['deleted'], 'validateDeletedFilter'],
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
            throw ValidationException::fromModel($this);
        }

        $query = $this->modelClass()::find()->filterDeleted(match ($this->deleted) {
            'only' => true,
            'with' => null,
            default => false,
        });
        foreach ($this->expandRoots() as $relation) {
            $query->with($relation);
        }
        if ($this->q !== null && $this->q !== '') {
            $this->applySearch($query, $this->q);
        }
        $this->applyFilters($query);

        return new ActiveDataProvider(['query' => $query]);
    }

    /**
     * Narrows the query to rows matching the search text `q`. Does nothing by default.
     *
     * @param ActiveQuery<T> $query
     */
    protected function applySearch(ActiveQuery $query, string $term): void {}

    /**
     * Applies the subclass's filter attributes. Does nothing by default.
     *
     * @param ActiveQuery<T> $query
     */
    protected function applyFilters(ActiveQuery $query): void {}

    /**
     * A condition matching rows where any of the columns contains $term, ignoring case and
     * accents ("acai" finds "Açaí"). Needs the unaccent extension.
     *
     * @param list<string> $columns
     *
     * @return array<int, mixed>
     */
    protected function unaccentLike(array $columns, string $term): array
    {
        $pattern = '%' . strtr($term, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
        $condition = ['or'];
        foreach ($columns as $column) {
            $condition[] = new Expression(
                sprintf('unaccent(%s) ILIKE unaccent(:search)', $this->modelClass()::getDb()->quoteColumnName($column)),
                [':search' => $pattern],
            );
        }

        return $condition;
    }

    public function validateDeletedFilter(string $attribute): void
    {
        // @phpstan-ignore property.dynamicName (a validator reads the attribute it's given)
        $value = $this->$attribute;
        if (!$this->deletedFilter && $value !== null && $value !== '') {
            $this->addError($attribute, Yii::t('app/error', 'This list does not filter by {attribute}.', ['attribute' => $attribute]));
        }
    }

    /**
     * @param array{allowed: 'fieldNames'|'expandNames'} $params
     */
    public function validateNames(string $attribute, array $params): void
    {
        $allowed = $params['allowed'] === 'fieldNames' ? $this->fieldNames() : $this->expandNames();
        // @phpstan-ignore property.dynamicName (a validator reads the attribute it's given)
        foreach ($this->names((string) $this->$attribute) as $name) {
            $root = explode('.', $name, 2)[0];
            if (!in_array($root, $allowed, true)) {
                $this->addError($attribute, Yii::t('app/error', 'Unknown name in {attribute}: {name}.', [
                    'attribute' => $attribute,
                    'name' => $name,
                ]));
            }
        }
    }

    /**
     * @return list<string>
     */
    private function fieldNames(): array
    {
        // An ActiveRecord's fields() lists the attributes it holds: give it all of them.
        $model = $this->model();
        foreach ($model->attributes() as $attribute) {
            $model->setAttribute($attribute, null);
        }

        return $this->namesOf($model->fields());
    }

    /**
     * @return list<string>
     */
    private function expandNames(): array
    {
        return $this->namesOf($this->model()->extraFields());
    }

    /**
     * The relations to eager-load: the root of each expanded name that is a relation.
     *
     * @return list<string>
     */
    private function expandRoots(): array
    {
        $model = $this->model();
        $roots = [];
        foreach ($this->names((string) $this->expand) as $name) {
            $root = explode('.', $name, 2)[0];
            if ($model->getRelation($root, false) !== null) {
                $roots[$root] = $name;
            }
        }

        return array_values($roots);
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
    private function names(string $list): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', $list)), static fn(string $name): bool => $name !== ''));
    }

    /**
     * @return T
     */
    private function model(): ActiveRecord
    {
        $class = $this->modelClass();
        // @phpstan-ignore function.alreadyNarrowedType (a check of the subclass, at runtime)
        if (!is_a($class, ActiveRecord::class, true)) {
            throw new InvalidConfigException(static::class . '::modelClass() must return an ActiveRecord class.');
        }

        return new $class();
    }
}
