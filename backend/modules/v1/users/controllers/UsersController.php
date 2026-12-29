<?php

declare(strict_types=1);

namespace app\modules\v1\users\controllers;

use app\core\enums\Resource;
use app\core\exceptions\ValidationException;
use app\core\models\User;
use app\core\rest\ActiveController;
use app\core\services\UserServiceInterface;
use app\modules\v1\users\requests\UserRequest;
use app\modules\v1\users\searches\UserSearch;
use BackedEnum;
use Override;
use Yii;
use yii\base\InvalidConfigException;
use yii\helpers\Url;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;

/**
 * The users admin: /api/users and /api/users/{id}, behind users:read and users:write.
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
     * @param string $id
     * @param mixed $module
     * @param array<string, mixed> $config
     */
    public function __construct(
        $id,
        $module,
        private readonly UserServiceInterface $userService,
        $config = [],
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
     * @throws InvalidConfigException
     */
    public function actionCreate(): User
    {
        $this->checkAccess('create');
        $request = $this->request();
        $user = $this->userService->createUser($request->userAttributes(), $request->password(), $request->roles);
        Yii::$app->response->setStatusCode(201);
        Yii::$app->response->getHeaders()->set('Location', Url::toRoute(['view', 'id' => $user->id], true));

        return $user;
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
        $request = $this->request();

        return $this->userService->updateUser($user, $request->userAttributes(), $request->password(), $request->roles, (int) Yii::$app->user->id);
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
     * @throws ValidationException
     * @throws InvalidConfigException
     */
    private function request(): UserRequest
    {
        $body = Yii::$app->request->getBodyParams();

        return $this->validate(new UserRequest(), is_array($body) ? $body : []);
    }
}
