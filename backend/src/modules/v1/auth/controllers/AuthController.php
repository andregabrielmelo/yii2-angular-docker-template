<?php

declare(strict_types=1);

namespace app\modules\v1\auth\controllers;

use app\core\exceptions\ValidationException;
use app\core\rest\Controller;
use app\domain\users\exceptions\EmailNotConfirmedException;
use app\domain\users\models\User;
use app\domain\users\services\UserServiceInterface;
use app\modules\v1\auth\requests\ChangePasswordRequest;
use app\modules\v1\auth\requests\EmailRequest;
use app\modules\v1\auth\requests\LoginRequest;
use app\modules\v1\auth\requests\RegisterRequest;
use app\modules\v1\auth\requests\ResetPasswordRequest;
use app\modules\v1\auth\requests\TokenRequest;
use Override;
use Random\RandomException;
use Yii;
use yii\base\InvalidConfigException;
use yii\base\Module;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\UnauthorizedHttpException;

/**
 * Sign-up, sign-in and the password flows. UserService does the work; this controller reads
 * the request and writes the response.
 *
 * Signing in returns an access token (`{access_token, token_type, expires_in}`), the only token
 * there is (ADR 013); `refresh` trades a still-valid one for a new one. Signing out is the
 * client forgetting its token.
 */
final class AuthController extends Controller
{
    #[Override]
    public array $noAuthActions = [
        'register', 'confirm-email', 'resend-confirmation', 'login', 'forgot-password', 'reset-password',
    ];

    public function __construct(
        string $id,
        Module $module,
        private readonly UserServiceInterface $userService,
        array $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * @throws ValidationException|InvalidConfigException
     */
    public function actionRegister(): void
    {
        $request = $this->validate(new RegisterRequest(), Yii::$app->request->bodyParams);
        $this->userService->register((string) $request->name, (string) $request->email, (string) $request->password);
        // 202: the account exists but isn't usable until the emailed link is followed.
        Yii::$app->response->setStatusCode(202);
    }

    /**
     * @throws ValidationException
     * @throws BadRequestHttpException|InvalidConfigException
     */
    public function actionConfirmEmail(): void
    {
        $request = $this->validate(new TokenRequest(), Yii::$app->request->bodyParams);
        $this->userService->confirmEmail((string) $request->token);
        Yii::$app->response->setStatusCode(204);
    }

    /**
     * @throws ValidationException|InvalidConfigException
     */
    public function actionResendConfirmation(): void
    {
        $request = $this->validate(new EmailRequest(), Yii::$app->request->bodyParams);
        $this->userService->resendConfirmation((string) $request->email);
        Yii::$app->response->setStatusCode(202);
    }

    /**
     * @return array<string, mixed>
     * @throws RandomException
     * @throws UnauthorizedHttpException
     * @throws ValidationException
     * @throws EmailNotConfirmedException
     * @throws ForbiddenHttpException|InvalidConfigException
     */
    public function actionLogin(): array
    {
        $request = $this->validate(new LoginRequest(), Yii::$app->request->bodyParams);

        return $this->userService->generateAccessToken($this->userService->authenticate((string) $request->email, (string) $request->password));
    }

    /**
     * A new access token for the signed-in user, while their current one is still valid.
     *
     * @return array<string, mixed>
     * @throws RandomException
     */
    public function actionRefresh(): array
    {
        /** @var User $user the authenticator let only a signed-in user through */
        $user = Yii::$app->user->identity;

        return $this->userService->generateAccessToken($user);
    }

    /**
     * @throws ValidationException|InvalidConfigException
     */
    public function actionForgotPassword(): void
    {
        $request = $this->validate(new EmailRequest(), Yii::$app->request->bodyParams);
        $this->userService->requestPasswordReset((string) $request->email);
        Yii::$app->response->setStatusCode(202);
    }

    /**
     * @throws ValidationException
     * @throws BadRequestHttpException|InvalidConfigException
     */
    public function actionResetPassword(): void
    {
        $request = $this->validate(new ResetPasswordRequest(), Yii::$app->request->bodyParams);
        $this->userService->resetPassword((string) $request->token, (string) $request->password);
        Yii::$app->response->setStatusCode(204);
    }

    /**
     * Changes the password; the token this client holds keeps working (ADR 013).
     *
     * @throws ValidationException|InvalidConfigException
     */
    public function actionChangePassword(): void
    {
        $request = $this->validate(new ChangePasswordRequest(), Yii::$app->request->bodyParams);
        /** @var User $user the authenticator let only a signed-in user through */
        $user = Yii::$app->user->identity;
        $this->userService->changePassword($user, (string) $request->current_password, (string) $request->password);
        Yii::$app->response->setStatusCode(204);
    }

    /**
     * @return array<string, list<string>>
     */
    protected function verbs(): array
    {
        return [
            ...parent::verbs(),
            'register' => ['POST'],
            'confirm-email' => ['POST'],
            'resend-confirmation' => ['POST'],
            'login' => ['POST'],
            'forgot-password' => ['POST'],
            'reset-password' => ['POST'],
            'refresh' => ['POST'],
            'change-password' => ['POST'],
        ];
    }
}
