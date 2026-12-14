<?php

declare(strict_types=1);

namespace api\modules\users\controllers;

use api\modules\users\searches\UserSearch;
use common\core\exceptions\ApiException;
use common\core\rest\ActiveController;
use common\core\web\CurrentUser;
use common\domain\users\AuthError;
use common\domain\users\User;
use Override;

/**
 * The users admin: /api/users and /api/users/{id}, behind users:read and users:write.
 * `?expand=role,permissions` adds each user's role and permissions.
 *
 * @extends ActiveController<User>
 */
final class UsersController extends ActiveController
{
    #[Override]
    public $modelClass = User::class;
    #[Override]
    public ?string $searchModelClass = UserSearch::class;
    #[Override]
    public ?string $resource = 'users';
    #[Override]
    public string $createScenario = User::SCENARIO_ADMIN_CREATE;
    #[Override]
    public string $updateScenario = User::SCENARIO_ADMIN_UPDATE;

    public function checkAccess(string $action, ?object $model = null, array $params = []): void
    {
        parent::checkAccess($action, $model, $params);
        if ($action === 'delete' && $model instanceof User && (string) $model->id === (string) CurrentUser::id()) {
            throw new ApiException(403, AuthError::OwnAccount);
        }
    }
}
