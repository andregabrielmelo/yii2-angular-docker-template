<?php

declare(strict_types=1);

namespace api\modules\users\controllers;

use common\core\exceptions\ApiException;
use common\core\rest\Controller;
use common\domain\users\AuthError;
use common\domain\users\User;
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
    public function actionView(): array
    {
        return $this->me()->toArray([], ['role', 'permissions']);
    }

    /**
     * @return array<string, mixed>
     */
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
