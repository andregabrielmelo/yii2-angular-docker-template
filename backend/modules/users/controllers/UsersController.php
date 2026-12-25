<?php

declare(strict_types=1);

namespace app\modules\users\controllers;

use app\core\enums\Role;
use app\core\enums\UserStatus;
use app\core\models\User;
use app\core\openapi\Components;
use app\core\rest\ActiveController;
use app\core\web\CurrentUser;
use app\modules\users\searches\UserSearch;
use OpenApi\Spec as OAS;
use Override;
use Yii;
use yii\web\ForbiddenHttpException;

/**
 * The users admin: /api/users and /api/users/{id}, behind users:read and users:write.
 * `?expand=role,permissions` adds each user's role and permissions.
 *
 * @extends ActiveController<User>
 */
#[OAS\Operation\Get(
    path: '/api/users',
    operationId: 'listUsers',
    summary: 'List users',
    description: 'Behind users:read. `?expand=role,permissions` adds each user\'s role and permissions.',
    tags: ['users'],
    parameters: [
        new OAS\Parameter(ref: '#/components/parameters/page'),
        new OAS\Parameter(ref: '#/components/parameters/limit'),
        new OAS\Parameter(ref: '#/components/parameters/sort'),
        new OAS\Parameter(ref: '#/components/parameters/q'),
        new OAS\Parameter(ref: '#/components/parameters/fields'),
        new OAS\Parameter(name: 'expand', in: 'query', description: 'role, permissions', schema: new OAS\Schema(type: 'string')),
        new OAS\Parameter(name: 'status', in: 'query', schema: new OAS\Schema(type: 'string', enum: [UserStatus::class])),
        new OAS\Parameter(name: 'role', in: 'query', schema: new OAS\Schema(type: 'string', enum: [Role::class])),
    ],
    responses: [
        new OAS\Response(response: 200, description: 'A page of users.', content: new OAS\MediaType\Json(ref: '#/components/schemas/UserPage')),
        new OAS\Response(response: 401, ref: Components::UNAUTHORIZED),
        new OAS\Response(response: 403, ref: Components::FORBIDDEN),
        new OAS\Response(response: 422, ref: Components::VALIDATION_FAILED),
    ],
)]
#[OAS\Operation\Post(
    path: '/api/users',
    operationId: 'createUser',
    summary: 'Create a user',
    tags: ['users'],
    requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(ref: '#/components/schemas/CreateUserRequest')),
    responses: [
        new OAS\Response(response: 201, description: 'Created.', content: new OAS\MediaType\Json(ref: '#/components/schemas/User')),
        new OAS\Response(response: 401, ref: Components::UNAUTHORIZED),
        new OAS\Response(response: 403, ref: Components::FORBIDDEN),
        new OAS\Response(response: 422, ref: Components::VALIDATION_FAILED),
    ],
)]
#[OAS\Operation\Get(
    path: '/api/users/{id}',
    operationId: 'getUser',
    summary: 'Get a user',
    tags: ['users'],
    parameters: [
        new OAS\Parameter(ref: '#/components/parameters/id'),
        new OAS\Parameter(ref: '#/components/parameters/fields'),
        new OAS\Parameter(name: 'expand', in: 'query', description: 'role, permissions', schema: new OAS\Schema(type: 'string')),
    ],
    responses: [
        new OAS\Response(response: 200, description: 'The user.', content: new OAS\MediaType\Json(ref: '#/components/schemas/User')),
        new OAS\Response(response: 401, ref: Components::UNAUTHORIZED),
        new OAS\Response(response: 403, ref: Components::FORBIDDEN),
        new OAS\Response(response: 404, ref: Components::NOT_FOUND),
    ],
)]
#[OAS\Operation\Patch(
    path: '/api/users/{id}',
    operationId: 'updateUser',
    summary: 'Change a user',
    description: 'Admins can\'t disable themselves or remove their own admin role (422).',
    tags: ['users'],
    parameters: [new OAS\Parameter(ref: '#/components/parameters/id')],
    requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(ref: '#/components/schemas/UpdateUserRequest')),
    responses: [
        new OAS\Response(response: 200, description: 'The user.', content: new OAS\MediaType\Json(ref: '#/components/schemas/User')),
        new OAS\Response(response: 401, ref: Components::UNAUTHORIZED),
        new OAS\Response(response: 403, ref: Components::FORBIDDEN),
        new OAS\Response(response: 404, ref: Components::NOT_FOUND),
        new OAS\Response(response: 409, ref: Components::CONFLICT),
        new OAS\Response(response: 422, ref: Components::VALIDATION_FAILED),
    ],
)]
#[OAS\Operation\Delete(
    path: '/api/users/{id}',
    operationId: 'deleteUser',
    summary: 'Delete a user',
    description: 'A soft delete: the user can no longer sign in and their email address is free again. 403 (forbidden) for your own account.',
    tags: ['users'],
    parameters: [new OAS\Parameter(ref: '#/components/parameters/id')],
    responses: [
        new OAS\Response(response: 204, description: 'Deleted.'),
        new OAS\Response(response: 401, ref: Components::UNAUTHORIZED),
        new OAS\Response(response: 403, ref: Components::FORBIDDEN),
        new OAS\Response(response: 404, ref: Components::NOT_FOUND),
    ],
)]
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
            throw new ForbiddenHttpException(Yii::t('app/error', 'You can\'t do this to your own account.'));
        }
    }
}
