<?php

declare(strict_types=1);

namespace app\modules\v1\users\controllers;

use app\core\models\User;
use app\core\rest\Controller;
use yii\db\Exception;
use yii\di\Instance;
use yii\web\Request;
use yii\web\UnauthorizedHttpException;
use yii\web\User as WebUser;

/**
 * The signed-in user's own account: GET /api/users/me (profile, roles and permissions, what the
 * frontend loads after signing in) and PATCH /api/users/me (name).
 */
final class MeController extends Controller
{
    /**
     * @return array<string, mixed>
     *
     * @throws UnauthorizedHttpException
     */
    public function actionView(): array
    {
        /** @var User $user */
        $user = Instance::ensure('user', WebUser::class)->identity;
        return $user->toArray([], ['roles', 'permissions']);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws UnauthorizedHttpException|Exception
     */
    public function actionUpdate(): array
    {
        /** @var User $user */
        $user = Instance::ensure('user', WebUser::class)->identity;
        $user->load(Instance::ensure('request', Request::class)->getBodyParams(), '');
        $user->save(false);

        return $user->toArray([], ['roles', 'permissions']);
    }

    /**
     * @return array<string, list<string>>
     */
    protected function verbs(): array
    {
        return ['view' => ['GET', 'HEAD'], 'update' => ['PATCH']];
    }
}
