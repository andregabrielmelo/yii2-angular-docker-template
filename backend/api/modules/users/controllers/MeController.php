<?php

declare(strict_types=1);

namespace api\modules\users\controllers;

use api\openapi\Components;
use common\core\exceptions\ApiException;
use common\core\rest\Controller;
use common\domain\users\AuthError;
use common\domain\users\User;
use OpenApi\Attributes as OA;
use yii\di\Instance;
use yii\web\Request;

/**
 * The signed-in user's own account: GET /api/users/me (profile, role and permissions, what the
 * frontend loads after signing in) and PATCH /api/users/me (name).
 */
final class MeController extends Controller
{
    /**
     * @return array<string, list<string>>
     */
    protected function verbs(): array
    {
        return ['view' => ['GET', 'HEAD'], 'update' => ['PATCH']];
    }

    /**
     * @return array<string, mixed>
     */
    #[OA\Get(
        path: '/api/users/me',
        operationId: 'getMe',
        summary: 'The signed-in user, with their role and permissions',
        tags: ['users'],
        responses: [
            new OA\Response(response: 200, description: 'The user.', content: new OA\JsonContent(ref: '#/components/schemas/CurrentUser')),
            new OA\Response(ref: Components::UNAUTHORIZED, response: 401),
        ],
    )]
    public function actionView(): array
    {
        return $this->me()->toArray([], ['role', 'permissions']);
    }

    /**
     * @return array<string, mixed>
     */
    #[OA\Patch(
        path: '/api/users/me',
        operationId: 'updateMe',
        summary: 'Change the signed-in user\'s name',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/UpdateProfileRequest')),
        tags: ['users'],
        responses: [
            new OA\Response(response: 200, description: 'The user.', content: new OA\JsonContent(ref: '#/components/schemas/CurrentUser')),
            new OA\Response(ref: Components::UNAUTHORIZED, response: 401),
            new OA\Response(ref: Components::CONFLICT, response: 409),
            new OA\Response(ref: Components::VALIDATION_FAILED, response: 422),
        ],
    )]
    public function actionUpdate(): array
    {
        $user = $this->me();
        $user->setScenario(User::SCENARIO_PROFILE);
        $body = Instance::ensure('request', Request::class)->getBodyParams();
        $this->validate($user, \is_array($body) ? $body : []);
        $user->save(false);

        return $user->toArray([], ['role', 'permissions']);
    }

    private function me(): User
    {
        $user = Instance::ensure('user', \yii\web\User::class)->getIdentity();
        if (!$user instanceof User) {
            throw new ApiException(401, AuthError::SessionExpired);
        }

        return $user;
    }
}
