<?php

declare(strict_types=1);

namespace app\modules\users\controllers;

use app\core\exceptions\ApiException;
use app\core\openapi\Components;
use app\core\rest\Controller;
use app\domain\users\AuthError;
use app\domain\users\User;
use OpenApi\Spec as OAS;
use yii\di\Instance;
use yii\web\Request;
use yii\web\User as WebUser;

use function is_array;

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
    #[OAS\Operation\Get(
        path: '/api/users/me',
        operationId: 'getMe',
        summary: 'The signed-in user, with their role and permissions',
        tags: ['users'],
        responses: [
            new OAS\Response(response: 200, description: 'The user.', content: new OAS\MediaType\Json(ref: '#/components/schemas/CurrentUser')),
            new OAS\Response(response: 401, ref: Components::UNAUTHORIZED),
        ],
    )]
    public function actionView(): array
    {
        return $this->me()->toArray([], ['role', 'permissions']);
    }

    /**
     * @return array<string, mixed>
     */
    #[OAS\Operation\Patch(
        path: '/api/users/me',
        operationId: 'updateMe',
        summary: 'Change the signed-in user\'s name',
        tags: ['users'],
        requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(ref: '#/components/schemas/UpdateProfileRequest')),
        responses: [
            new OAS\Response(response: 200, description: 'The user.', content: new OAS\MediaType\Json(ref: '#/components/schemas/CurrentUser')),
            new OAS\Response(response: 401, ref: Components::UNAUTHORIZED),
            new OAS\Response(response: 409, ref: Components::CONFLICT),
            new OAS\Response(response: 422, ref: Components::VALIDATION_FAILED),
        ],
    )]
    public function actionUpdate(): array
    {
        $user = $this->me();
        $user->setScenario(User::SCENARIO_PROFILE);
        $body = Instance::ensure('request', Request::class)->getBodyParams();
        $this->validate($user, is_array($body) ? $body : []);
        $user->save(false);

        return $user->toArray([], ['role', 'permissions']);
    }

    private function me(): User
    {
        $user = Instance::ensure('user', WebUser::class)->getIdentity();
        if (!$user instanceof User) {
            throw new ApiException(401, AuthError::SessionExpired);
        }

        return $user;
    }
}
