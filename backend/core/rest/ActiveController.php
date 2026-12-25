<?php

declare(strict_types=1);

namespace app\core\rest;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\di\Instance;
use yii\rest\CreateAction;
use yii\rest\DeleteAction;
use yii\rest\IndexAction;
use yii\rest\OptionsAction;
use yii\rest\UpdateAction;
use yii\rest\ViewAction;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Request;
use yii\web\User;

use function count;

/**
 * CRUD endpoints for one model: index (paginated, sorted, searchable), view, create, update and
 * delete (soft, when the table supports it).
 *
 * - Lists: `page`, `limit` (default 20, at most 100), `sort` (`-created_at,name`), `q` and the
 *   filters of $searchModelClass. Soft-deleted rows are never listed nor found.
 * - Permissions: `<resource>:read` for index and view, `<resource>:write` for the rest
 *   (permissionActions() changes the mapping). Without a $resource every action is forbidden.
 * - scope(): narrows every query (list and single item), the place for ownership or tenancy.
 * - $cloneable: adds `clone` (POST /<resource>/{id}/clone, CloneAction), for a model with a
 *   CloneableBehavior; its route needs `'extraPatterns' => ['POST {id}/clone' => 'clone']`.
 *
 * @template T of ActiveRecord
 */
abstract class ActiveController extends Controller
{
    public const int DEFAULT_PAGE_SIZE = 20;
    public const int MAX_PAGE_SIZE = 100;

    /** @var class-string<T> */
    public $modelClass;

    /** @var class-string<SearchModel<T>>|null Filters and search for index; null lists every row. */
    public ?string $searchModelClass = null;

    /** The permission prefix: `users` gives users:read and users:write. */
    public ?string $resource = null;

    /** Whether to add the clone action (the model needs a CloneableBehavior). */
    public bool $cloneable = false;

    public string $createScenario = Model::SCENARIO_DEFAULT;
    public string $updateScenario = Model::SCENARIO_DEFAULT;

    /** @var array<string, int> The order when the request has no `sort`. */
    public array $defaultOrder = ['id' => SORT_DESC];

    public function init(): void
    {
        parent::init();
        // @phpstan-ignore function.alreadyNarrowedType, cast.useless (a check of the subclass, at runtime)
        if (!is_a((string) $this->modelClass, ActiveRecord::class, true)) {
            throw new InvalidConfigException(static::class . '::$modelClass must be a ' . ActiveRecord::class . '.');
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function actions(): array
    {
        $common = ['modelClass' => $this->modelClass, 'checkAccess' => $this->checkAccess(...)];

        $actions = [
            'index' => [
                'class' => IndexAction::class,
                ...$common,
                'prepareDataProvider' => $this->prepareDataProvider(...),
            ],
            'view' => ['class' => ViewAction::class, ...$common, 'findModel' => $this->findModel(...)],
            'create' => ['class' => CreateAction::class, ...$common, 'scenario' => $this->createScenario],
            'update' => [
                'class' => UpdateAction::class,
                ...$common,
                'scenario' => $this->updateScenario,
                'findModel' => $this->findModel(...),
            ],
            'delete' => ['class' => DeleteAction::class, ...$common, 'findModel' => $this->findModel(...)],
            'options' => ['class' => OptionsAction::class],
        ];
        if ($this->cloneable) {
            $actions['clone'] = [
                'class' => CloneAction::class,
                ...$common,
                'scenario' => $this->createScenario,
                'findModel' => $this->findModel(...),
            ];
        }

        return $actions;
    }

    public function prepareDataProvider(IndexAction $action): ActiveDataProvider
    {
        $params = Instance::ensure('request', Request::class)->getQueryParams();
        if ($this->searchModelClass !== null) {
            $dataProvider = Yii::createObject($this->searchModelClass)->search($params);
        } else {
            $dataProvider = new ActiveDataProvider(['query' => $this->modelClass::find()->notDeleted()]);
        }

        $query = $dataProvider->query;
        if ($query instanceof ActiveQuery) {
            $this->scope($query);
        }
        // The parameter names are explicit: Yii names them after the data provider's id
        // otherwise, which is dp-<n>-sort for every provider but a process's first.
        $dataProvider->setPagination([
            'pageParam' => 'page',
            'pageSizeParam' => 'limit',
            'defaultPageSize' => self::DEFAULT_PAGE_SIZE,
            'pageSizeLimit' => [1, self::MAX_PAGE_SIZE],
            // A page past the end is empty, not the last page again.
            'validatePage' => false,
        ]);
        $dataProvider->setSort([
            'sortParam' => 'sort',
            'defaultOrder' => $this->defaultOrder,
            'attributes' => $this->sortAttributes(),
        ]);

        return $dataProvider;
    }

    /**
     * @return T
     *
     * @throws NotFoundHttpException
     */
    public function findModel(string $id): ActiveRecord
    {
        $modelClass = $this->modelClass;
        $keys = $modelClass::primaryKey();
        if (count($keys) !== 1) {
            throw new InvalidConfigException($modelClass . ' needs a single-column primary key for the REST actions.');
        }

        $query = $modelClass::find()->andWhere([$modelClass::tableName() . '.' . $keys[0] => $id])->notDeleted();
        $this->scope($query);
        $model = $query->one();
        if (!$model instanceof $modelClass) {
            throw new NotFoundHttpException(Yii::t('app/error', 'The item was not found.'));
        }

        return $model;
    }

    /**
     * @param array<string, mixed> $params
     *
     * @throws ForbiddenHttpException
     */
    public function checkAccess(string $action, ?object $model = null, array $params = []): void
    {
        $permission = $this->permissionFor($action);
        if ($permission === null || !Instance::ensure('user', User::class)->can($permission)) {
            throw new ForbiddenHttpException(Yii::t('app/error', 'You are not allowed to do this.'));
        }
    }

    /**
     * Which permission level each action needs, appended to $resource (`users:read`).
     *
     * @return array<string, string>
     */
    protected function permissionActions(): array
    {
        return [
            'index' => 'read',
            'view' => 'read',
            'create' => 'write',
            'update' => 'write',
            'delete' => 'write',
            'clone' => 'write',
        ];
    }

    protected function permissionFor(string $action): ?string
    {
        $level = $this->permissionActions()[$action] ?? null;

        return $this->resource === null || $level === null ? null : $this->resource . ':' . $level;
    }

    /**
     * Narrows the list and single-item queries, e.g. to the rows the user owns. Unrestricted by
     * default.
     *
     * @param ActiveQuery<T> $query
     */
    protected function scope(ActiveQuery $query): void {}

    /**
     * The attributes the list can be sorted by; empty means every column of the model.
     *
     * @return array<int|string, mixed>
     */
    protected function sortAttributes(): array
    {
        return [];
    }

    /**
     * @return array<string, list<string>>
     */
    protected function verbs(): array
    {
        return [
            'index' => ['GET', 'HEAD'],
            'view' => ['GET', 'HEAD'],
            'create' => ['POST'],
            'update' => ['PUT', 'PATCH'],
            'delete' => ['DELETE'],
            'clone' => ['POST'],
        ];
    }
}
