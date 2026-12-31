<?php

declare(strict_types=1);

namespace app\modules\v1\users\controllers;

use app\core\exceptions\ValidationException;
use app\core\rest\Controller;
use app\domain\users\models\User;
use Yii;
use yii\base\InvalidConfigException;
use yii\db\Exception;
use yii\web\UnauthorizedHttpException;

/**
 * The signed-in user's own account: GET /api/v1/users/me (profile, roles and permissions, what the
 * frontend loads after signing in) and PATCH /api/v1/users/me (name).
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
        $user = Yii::$app->user->identity;
        return $user->toArray([], ['roles', 'permissions']);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws UnauthorizedHttpException|ValidationException|Exception|InvalidConfigException
     */
    public function actionUpdate(): array
    {
        /** @var User $user */
        $user = Yii::$app->user->identity;
        // The profile scenario: the name only, never the email, status or roles.
        $user->setScenario(User::SCENARIO_PROFILE);
        $this->validate($user, Yii::$app->request->bodyParams);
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
