<?php

declare(strict_types=1);

namespace app\core\rest;

use app\core\base\SearchModel;
use app\core\db\ActiveQuery;
use app\core\db\ActiveRecord;
use app\core\exceptions\ValidationException;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\Model;
use yii\data\ActiveDataProvider;
use yii\di\Instance;
use yii\filters\AccessControl;
use yii\rest\CreateAction;
use yii\rest\DeleteAction;
use yii\rest\IndexAction;
use yii\rest\UpdateAction;
use yii\rest\ViewAction;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Request;

/**
 * CRUD endpoints for one model: index (paginated, sorted, searchable), view, create, update and
 * delete (soft, when the table supports it).
 *
 * - Lists: `page`, `limit` (default 20, at most 100), `sort` (`-created_at,name`), `q` and the
 *   filters of $searchModelClass. Soft-deleted rows are never listed nor found.
 * - Permissions: `<resource>:read` for index and view, `<resource>:write` for the rest
 *   (permissionActions() changes the mapping), checked by Yii's AccessControl filter before the
 *   action runs. Without a $resource every action is forbidden. checkAccess() is Yii's hook for
 *   rules about one record (it gets the model); it allows everything by default.
 * - scope(): narrows every query (list and single item), the place for ownership or tenancy.
 *
 * @template T of ActiveRecord
 */
abstract class ActiveController extends Controller
{
    public const int DEFAULT_PAGE_SIZE = 20;
    public const int MAX_PAGE_SIZE = 100;

    /** @var class-string<T> */
    public string $modelClass;

    /** @var class-string<SearchModel<T>>|null Filters and search for index; null lists every row. */
    public ?string $searchModelClass = null;

    /** The permission prefix: `users` gives users:read and users:write. */
    public ?string $resource = null;

    public string $createScenario = Model::SCENARIO_DEFAULT;
    public string $updateScenario = Model::SCENARIO_DEFAULT;

    /** @var array<string, int> The order when the request has no `sort`. */
    public array $defaultOrder = ['id' => SORT_DESC];

    /**
     * Adds the permission check: each level in permissionActions() allows its actions to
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
        if ($this->resource !== null) {
            $byLevel = [];
            foreach ($this->permissionActions() as $action => $level) {
                $byLevel[$level][] = $action;
            }
            foreach ($byLevel as $level => $actions) {
                $rules[] = ['allow' => true, 'actions' => $actions, 'permissions' => ["$this->resource:$level"]];
            }
        }

        return [
            ...parent::behaviors(),
            'access' => [
                'class' => AccessControl::class,
                'rules' => $rules,
                'denyCallback' => static fn(): never => throw new ForbiddenHttpException(Yii::t('app/error', 'You are not allowed to do this.')),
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
                'checkAccess' => $this->checkAccess(...),
                'findModel' => $this->findModel(...),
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
                'checkAccess' => $this->checkAccess(...),
                'findModel' => $this->findModel(...),
                'scenario' => $this->updateScenario,
            ],
            'delete' => [
                'class' => DeleteAction::class,
                'modelClass' => $this->modelClass,
                'checkAccess' => $this->checkAccess(...),
                'findModel' => $this->findModel(...),
            ],
            'options' => ['class' => OptionsAction::class],
        ];
    }

    /**
     * @throws ValidationException
     * @throws InvalidConfigException
     */
    public function prepareDataProvider(IndexAction $action): ActiveDataProvider
    {
        if ($this->searchModelClass !== null) {
            $dataProvider = Yii::createObject($this->searchModelClass)->search(Instance::ensure('request', Request::class)->getQueryParams());
        } else {
            $dataProvider = new ActiveDataProvider(['query' => $this->modelClass::find()->notDeleted()]);
        }
        $query = $dataProvider->query;
        if ($query instanceof ActiveQuery) {
            $this->scope($query);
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
     * The record the view, update and delete actions work on: by primary key, not soft-deleted,
     * within scope().
     *
     * @return T
     *
     * @throws NotFoundHttpException
     * @throws InvalidConfigException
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
     * Narrows the list and single-item queries, e.g. to the rows the user owns. Unrestricted by
     * default.
     *
     * @param ActiveQuery<T> $query
     */
    protected function scope(ActiveQuery $query): void {}

    /**
     * A rule about one record, run by the actions once they have it (the permission was
     * checked before, by the `access` filter). Throw a ForbiddenHttpException to refuse.
     *
     * @param array<string, mixed> $params
     *
     * @throws ForbiddenHttpException
     */
    public function checkAccess(string $action, ?object $model = null, array $params = []): void {}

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
