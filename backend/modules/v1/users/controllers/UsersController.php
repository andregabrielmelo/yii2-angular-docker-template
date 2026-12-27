<?php

declare(strict_types=1);

namespace app\modules\v1\users\controllers;

use app\core\models\User;
use app\core\rest\ActiveController;
use app\modules\v1\users\searches\UserSearch;
use Override;
use Yii;
use yii\di\Instance;
use yii\web\ForbiddenHttpException;
use yii\web\User as WebUser;

/**
 * The users admin: /api/users and /api/users/{id}, behind users:read and users:write.
 * `?expand=roles,permissions` adds each user's roles and permissions.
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
    public ?string $resource = 'users';
    #[Override]
    public string $createScenario = User::SCENARIO_ADMIN_CREATE;
    #[Override]
    public string $updateScenario = User::SCENARIO_ADMIN_UPDATE;

    /**
     * Nobody deletes their own account here.
     *
     * @param array<string, mixed> $params
     * @throws ForbiddenHttpException
     */
    #[Override]
    public function checkAccess(string $action, ?object $model = null, array $params = []): void
    {
        if ($action === 'delete' && $model instanceof User && $model->id === Instance::ensure('user', WebUser::class)->id) {
            throw new ForbiddenHttpException(Yii::t('app/error', 'You can\'t do this to your own account.'));
        }
    }
}
