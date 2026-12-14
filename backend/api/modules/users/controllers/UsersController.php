<?php

declare(strict_types=1);

namespace api\modules\users\controllers;

use api\modules\users\searches\UserSearch;
use api\openapi\Components;
use common\core\exceptions\ApiException;
use common\core\rest\ActiveController;
use common\core\web\CurrentUser;
use common\domain\users\AuthError;
use common\domain\users\Role;
use common\domain\users\User;
use common\domain\users\UserStatus;
use OpenApi\Attributes as OA;
use Override;

/**
 * The users admin: /api/users and /api/users/{id}, behind users:read and users:write.
 * `?expand=role,permissions` adds each user's role and permissions.
 *
 * @extends ActiveController<User>
 */
#[OA\Get(
    path: '/api/users',
    operationId: 'listUsers',
    summary: 'List users',
    tags: ['users'],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/page'),
        new OA\Parameter(ref: '#/components/parameters/limit'),
        new OA\Parameter(ref: '#/components/parameters/sort'),
        new OA\Parameter(ref: '#/components/parameters/q'),
        new OA\Parameter(ref: '#/components/parameters/fields'),
        new OA\Parameter(name: 'expand', description: 'role, permissions', in: 'query', schema: new OA\Schema(type: 'string')),
        new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: UserStatus::class)),
        new OA\Parameter(name: 'role', in: 'query', schema: new OA\Schema(type: 'string', enum: Role::class)),
    ],
    responses: [
        new OA\Response(response: 200, description: 'A page of users.', content: new OA\JsonContent(ref: '#/components/schemas/UserPage')),
        new OA\Response(ref: Components::UNAUTHORIZED, response: 401),
        new OA\Response(ref: Components::FORBIDDEN, response: 403),
        new OA\Response(ref: Components::VALIDATION_FAILED, response: 422),
    ],
)]
#[OA\Post(
    path: '/api/users',
    operationId: 'createUser',
    summary: 'Create a user',
    requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/CreateUserRequest')),
    tags: ['users'],
    responses: [
        new OA\Response(response: 201, description: 'Created.', content: new OA\JsonContent(ref: '#/components/schemas/User')),
        new OA\Response(ref: Components::UNAUTHORIZED, response: 401),
        new OA\Response(ref: Components::FORBIDDEN, response: 403),
        new OA\Response(ref: Components::VALIDATION_FAILED, response: 422),
    ],
)]
#[OA\Get(
    path: '/api/users/{id}',
    operationId: 'getUser',
    summary: 'Get a user',
    tags: ['users'],
    parameters: [
        new OA\Parameter(ref: '#/components/parameters/id'),
        new OA\Parameter(ref: '#/components/parameters/fields'),
        new OA\Parameter(name: 'expand', description: 'role, permissions', in: 'query', schema: new OA\Schema(type: 'string')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'The user.', content: new OA\JsonContent(ref: '#/components/schemas/User')),
        new OA\Response(ref: Components::UNAUTHORIZED, response: 401),
        new OA\Response(ref: Components::FORBIDDEN, response: 403),
        new OA\Response(ref: Components::NOT_FOUND, response: 404),
    ],
)]
#[OA\Patch(path: '/api/users/{id}', operationId: 'updateUser', description: 'Admins can\'t disable themselves or remove their own admin role (422).', summary: 'Change a user', requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/UpdateUserRequest')), tags: ['users'], parameters: [new OA\Parameter(ref: '#/components/parameters/id')], responses: [
    new OA\Response(response: 200, description: 'The user.', content: new OA\JsonContent(ref: '#/components/schemas/User')),
    new OA\Response(ref: Components::UNAUTHORIZED, response: 401),
    new OA\Response(ref: Components::FORBIDDEN, response: 403),
    new OA\Response(ref: Components::NOT_FOUND, response: 404),
    new OA\Response(ref: Components::CONFLICT, response: 409),
    new OA\Response(ref: Components::VALIDATION_FAILED, response: 422),
])]
#[OA\Delete(path: '/api/users/{id}', operationId: 'deleteUser', description: 'A soft delete: the user can no longer sign in and their email address is free again. 403 (own_account) for your own account.', summary: 'Delete a user', tags: ['users'], parameters: [new OA\Parameter(ref: '#/components/parameters/id')], responses: [
    new OA\Response(response: 204, description: 'Deleted.'),
    new OA\Response(ref: Components::UNAUTHORIZED, response: 401),
    new OA\Response(ref: Components::FORBIDDEN, response: 403),
    new OA\Response(ref: Components::NOT_FOUND, response: 404),
])]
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
