<?php

declare(strict_types=1);

namespace app\modules\v1\users\controllers;

use app\core\exceptions\ValidationException;
use app\core\rest\ActiveController;
use app\domain\users\enums\Resource;
use app\domain\users\models\User;
use app\domain\users\queries\UserActiveQuery;
use app\domain\users\services\UserServiceInterface;
use app\modules\v1\users\requests\UserRequest;
use app\modules\v1\users\searches\UserSearch;
use BackedEnum;
use Override;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\Module;
use yii\helpers\Url;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/**
 * The users admin: /api/v1/users and /api/v1/users/{id}, behind users:read and users:write.
 * `?expand=roles,permissions` adds each user's roles and permissions. Create and update go through
 * UserService, which hashes the password and assigns the roles.
 *
 * @extends ActiveController<User>
 */
final class UsersController extends ActiveController
{
    #[Override]
    public string $modelClass = User::class;
    #[Override]
    public ?string $searchModelClass = UserSearch::class;
    #[Override]
    public ?BackedEnum $resource = Resource::Users;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        string $id,
        Module $module,
        private readonly UserServiceInterface $userService,
        array $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * Yii's actions, but create and update: they're this controller's own.
     *
     * @return array<string, array<string, mixed>>
     */
    #[Override]
    public function actions(): array
    {
        $actions = parent::actions();
        unset($actions['create'], $actions['update']);

        return $actions;
    }

    /**
     * @throws ForbiddenHttpException
     * @throws ValidationException
     */
    public function actionCreate(): User
    {
        $this->checkAccess('create');
        $request = $this->validate(new UserRequest(), Yii::$app->request->bodyParams);
        $user = $this->userService->createUser($request->attributes, $request->password, $request->roles);
        Yii::$app->response->statusCode = 201;
        Yii::$app->response->getHeaders()->set('Location', Url::toRoute(['view', 'id' => $user->id], true));

        return $user;
    }

    /**
     * Users who aren't deleted: a deleted user is a 404 for view, update and delete, and the plain
     * index never lists one.
     *
     * @return UserActiveQuery<User>
     *
     * @throws InvalidConfigException
     */
    #[Override]
    protected function query(): UserActiveQuery
    {
        return User::find()->notDeleted();
    }

    /**
     * Nobody deletes their own account here.
     *
     * @param array<string, mixed> $params
     *
     * @throws ForbiddenHttpException
     */
    #[Override]
    public function checkAccess(string $action, ?object $model = null, array $params = []): void
    {
        if ($action === 'delete' && $model instanceof User && $model->id === Yii::$app->user->id) {
            throw new ForbiddenHttpException(Yii::t('app/error', 'You can\'t do this to your own account.'));
        }
    }

    /**
     * @throws ForbiddenHttpException
     * @throws NotFoundHttpException
     * @throws ValidationException
     * @throws InvalidConfigException
     */
    public function actionUpdate(string $id): User
    {
        $user = $this->findModel($id);
        $this->checkAccess('update', $user);
        $request = $this->validate(new UserRequest(), Yii::$app->request->bodyParams);
        // A field left out is null here, and stays as it is on the user.
        $attributes = array_filter($request->attributes, static fn(mixed $value): bool => $value !== null);

        return $this->userService->updateUser($user, $attributes, $request->password, $request->roles, (int) Yii::$app->user->id);
    }
}
