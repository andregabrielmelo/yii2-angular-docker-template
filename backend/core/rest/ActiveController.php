<?php

declare(strict_types=1);

namespace app\core\rest;

use app\core\base\SearchModel;
use app\core\db\ActiveRecord;
use app\core\exceptions\ValidationException;
use BackedEnum;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\db\ActiveQuery;
use yii\filters\AccessControl;
use yii\rest\CreateAction;
use yii\rest\DeleteAction;
use yii\rest\IndexAction;
use yii\rest\OptionsAction;
use yii\rest\UpdateAction;
use yii\rest\ViewAction;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/**
 * CRUD endpoints for one model, with Yii's actions: index (paginated, sorted, searchable), view,
 * create, update and delete (the model's delete()).
 *
 * - Lists: `page`, `limit` (default 20, at most 100), `sort` (`-created_at,name`), `q` and the
 *   filters of $searchModelClass.
 * - Records: findModel() and the plain index (no $searchModelClass) start from query(), every row
 *   by default. A controller that hides some (deleted users) overrides it.
 * - Permissions: `<resource>:read` for index and view, `<resource>:write` for the rest
 *   (getPermissionActions() changes the mapping), checked by Yii's AccessControl filter before the
 *   action runs. Without a $resource every action is forbidden. checkAccess() is Yii's hook for
 *   rules about one record (it gets the model); it allows everything by default.
 *
 * @template T of ActiveRecord
 *
 * @property-read array<string, list<string>> $permissionActions
 */
abstract class ActiveController extends Controller
{
    public const int DEFAULT_PAGE_SIZE = 20;
    public const int MAX_PAGE_SIZE = 100;

    /** @var class-string<T> */
    public string $modelClass;

    /** @var class-string<SearchModel<T>>|null Filters and search for index; null lists every row. */
    public ?string $searchModelClass = null;

    /**
     * The permission prefix, a Resource case: Resource::Users gives users:read and users:write.
     * Typed BackedEnum so the tests can use resources of their own, not in Resource.
     */
    public ?BackedEnum $resource = null;

    public string $createScenario = Model::SCENARIO_DEFAULT;
    public string $updateScenario = Model::SCENARIO_DEFAULT;

    /** @var array<string, int> The order when the request has no `sort`. */
    public array $defaultOrder = ['id' => SORT_DESC];

    /**
     * Adds the permission check: each level in getPermissionActions() allows its actions to
     * holders of `<resource>:<level>`; anything else is a 403. `options` stays open (CORS
     * preflight, no token).
     *
     * @return array<string, mixed>
     *
     * @throws InvalidConfigException
     */
    public function behaviors(): array
    {
        $rules = [['allow' => true, 'actions' => ['options']]];
        if ($this->resource instanceof BackedEnum) {
            foreach ($this->permissionActions as $permission => $actions) {
                $rules[] = ['allow' => true, 'actions' => $actions, 'permissions' => ["{$this->resource->value}:$permission"]];
            }
        }

        return [
            ...parent::behaviors(),
            'access' => [
                'class' => AccessControl::class,
                'rules' => $rules,
                'denyCallback' => static::denyAccess(...),
            ],
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function actions(): array
    {
        return [
            'index' => [
                'class' => IndexAction::class,
                'modelClass' => $this->modelClass,
                'checkAccess' => $this->checkAccess(...),
                'prepareDataProvider' => $this->prepareDataProvider(...),
            ],
            'view' => [
                'class' => ViewAction::class,
                'modelClass' => $this->modelClass,
                'findModel' => $this->findModel(...),
                'checkAccess' => $this->checkAccess(...),
            ],
            'create' => [
                'class' => CreateAction::class,
                'modelClass' => $this->modelClass,
                'checkAccess' => $this->checkAccess(...),
                'scenario' => $this->createScenario,
            ],
            'update' => [
                'class' => UpdateAction::class,
                'modelClass' => $this->modelClass,
                'findModel' => $this->findModel(...),
                'checkAccess' => $this->checkAccess(...),
                'scenario' => $this->updateScenario,
            ],
            'delete' => [
                'class' => DeleteAction::class,
                'modelClass' => $this->modelClass,
                'findModel' => $this->findModel(...),
                'checkAccess' => $this->checkAccess(...),
            ],
            'options' => ['class' => OptionsAction::class],
        ];
    }

    /**
     * The index action's data provider: the search model's when there is one.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter") IndexAction passes itself; an override may use it
     *
     * @throws ValidationException
     * @throws InvalidConfigException
     */
    public function prepareDataProvider(IndexAction $action): ActiveDataProvider
    {
        if ($this->searchModelClass !== null) {
            $dataProvider = Yii::createObject($this->searchModelClass)->search(Yii::$app->request->queryParams);
        } else {
            $dataProvider = new ActiveDataProvider(['query' => $this->query()]);
        }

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
        ]);

        return $dataProvider;
    }

    /**
     * The record an action works on, by its key (`1`, or `1,2` for a composite key), among the
     * rows query() returns.
     *
     * @return T
     *
     * @throws NotFoundHttpException
     * @throws InvalidConfigException
     */
    public function findModel(string $id): ActiveRecord
    {
        $keys = $this->modelClass::primaryKey();
        $values = count($keys) > 1 ? explode(',', $id) : [$id];
        $model = count($keys) === count($values)
            ? $this->query()->andWhere(array_combine($keys, $values))->one()
            : null;

        return $model instanceof $this->modelClass
            ? $model
            : throw new NotFoundHttpException(Yii::t('app/error', 'This item doesn\'t exist.'));
    }

    /**
     * The rows the actions may reach: every row of the model; override to leave some out.
     *
     * @return ActiveQuery<T>
     *
     * @throws InvalidConfigException
     */
    protected function query(): ActiveQuery
    {
        return $this->modelClass::find();
    }

    /**
     * A rule about one record, run by the actions once they have it (the permission was
     * checked before, by the `access` filter). Throw a ForbiddenHttpException to refuse.
     *
     * @SuppressWarnings("PHPMD.UnusedFormalParameter") a hook: this one allows everything, overrides read them
     *
     * @param array<string, mixed> $params
     *
     * @throws ForbiddenHttpException
     */
    public function checkAccess(string $action, ?object $model = null, array $params = []): void {}

    /**
     * The actions each permission level allows, the level appended to $resource's value (`users:read`).
     *
     * @return array<string, list<string>>
     */
    protected function getPermissionActions(): array
    {
        return [
            'read' => ['index', 'view'],
            'write' => ['create', 'update', 'delete'],
        ];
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
        ];
    }
}
