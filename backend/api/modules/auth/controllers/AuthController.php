<?php

declare(strict_types=1);

namespace api\modules\auth\controllers;

use api\modules\auth\requests\ChangePasswordRequest;
use api\modules\auth\requests\EmailRequest;
use api\modules\auth\requests\LoginRequest;
use api\modules\auth\requests\RegisterRequest;
use api\modules\auth\requests\ResetPasswordRequest;
use api\modules\auth\requests\TokenRequest;
use common\core\auth\JwtIssuer;
use common\core\auth\RefreshCookie;
use common\core\auth\RefreshTokenService;
use common\core\exceptions\ApiException;
use common\core\filters\RateLimitFilter;
use common\core\filters\RequireJsonFilter;
use common\core\rest\Controller;
use common\domain\users\AuthError;
use common\domain\users\User;
use common\domain\users\UserService;
use Override;
use yii\di\Instance;
use yii\web\Request;
use yii\web\Response;

/**
 * Sign-up, sign-in and the password flows.
 *
 * Signing in returns an access token (`{access_token, token_type, expires_in}`) and sets the
 * refresh token as an HttpOnly cookie scoped to /api/auth; `refresh` trades the cookie for a new
 * pair. Clients that aren't browsers send `"client": "cli"` and get the refresh token in the
 * body instead, and send it back as `refresh_token`.
 */
final class AuthController extends Controller
{
    #[Override]
    public array $noAuthActions = [
        'register', 'confirm-email', 'resend-confirmation', 'login', 'refresh', 'logout', 'forgot-password', 'reset-password',
    ];

    public function __construct(
        $id,
        $module,
        private readonly UserService $users,
        $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    public function behaviors(): array
    {
        $email = static fn(Request $request): mixed => $request->getBodyParam('email');

        return [
            ...parent::behaviors(),
            // Requests that act on the refresh cookie must be JSON: a cross-site form can't send it.
            'requireJson' => ['class' => RequireJsonFilter::class, 'only' => ['refresh', 'logout']],
            'loginLimit' => ['class' => RateLimitFilter::class, 'only' => ['login'], 'limit' => 10, 'window' => 900, 'key' => $email],
            'registerLimit' => ['class' => RateLimitFilter::class, 'only' => ['register'], 'limit' => 10, 'window' => 3600],
            'emailLimit' => [
                'class' => RateLimitFilter::class,
                'only' => ['resend-confirmation', 'forgot-password'],
                'limit' => 5,
                'window' => 3600,
                'key' => $email,
            ],
            'linkLimit' => ['class' => RateLimitFilter::class, 'only' => ['confirm-email', 'reset-password'], 'limit' => 20, 'window' => 900],
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    protected function verbs(): array
    {
        return array_fill_keys([...$this->noAuthActions, 'change-password'], ['POST']);
    }

    public function actionRegister(): void
    {
        $request = $this->validate(new RegisterRequest(), $this->body());
        $this->users->register((string) $request->name, (string) $request->email, (string) $request->password);
        // 202: the account exists but isn't usable until the emailed link is followed.
        $this->response()->setStatusCode(202);
    }

    public function actionConfirmEmail(): void
    {
        $request = $this->validate(new TokenRequest(), $this->body());
        $this->users->confirmEmail((string) $request->token);
        $this->response()->setStatusCode(204);
    }

    public function actionResendConfirmation(): void
    {
        $request = $this->validate(new EmailRequest(), $this->body());
        $this->users->resendConfirmation((string) $request->email);
        $this->response()->setStatusCode(202);
    }

    /**
     * @return array<string, mixed>
     */
    public function actionLogin(): array
    {
        $request = $this->validate(new LoginRequest(), $this->body());
        $user = $this->users->authenticate((string) $request->email, (string) $request->password);

        return $this->signIn($user, $request->isCli());
    }

    /**
     * @return array<string, mixed>
     */
    public function actionRefresh(): array
    {
        $fromBody = $this->request()->getBodyParam('refresh_token');
        $token = \is_string($fromBody) && $fromBody !== '' ? $fromBody : $this->cookie()->read($this->request());
        $rotation = $token === null ? null : $this->refreshTokens()->rotate($token, $this->request()->getUserAgent(), $this->request()->getUserIP());
        $user = $rotation instanceof \common\core\auth\Rotation ? User::findIdentity($rotation->userId) : null;
        if (!$rotation instanceof \common\core\auth\Rotation || !$user instanceof \common\domain\users\User) {
            $this->cookie()->clear($this->response());

            throw new ApiException(401, AuthError::SessionExpired);
        }

        $result = $this->accessToken($user);
        if ($rotation->next instanceof \common\core\auth\IssuedRefreshToken) {
            if (\is_string($fromBody) && $fromBody !== '') {
                $result['refresh_token'] = $rotation->next->value;
                $result['refresh_expires_at'] = $rotation->next->expiresAt->format(DATE_ATOM);
            } else {
                $this->cookie()->set($this->response(), $rotation->next);
            }
        }

        return $result;
    }

    public function actionLogout(): void
    {
        $fromBody = $this->request()->getBodyParam('refresh_token');
        $token = \is_string($fromBody) && $fromBody !== '' ? $fromBody : $this->cookie()->read($this->request());
        if ($token !== null) {
            $this->refreshTokens()->revokeFamily($token);
        }
        $this->cookie()->clear($this->response());
        $this->response()->setStatusCode(204);
    }

    public function actionForgotPassword(): void
    {
        $request = $this->validate(new EmailRequest(), $this->body());
        $this->users->requestPasswordReset((string) $request->email);
        $this->response()->setStatusCode(202);
    }

    public function actionResetPassword(): void
    {
        $request = $this->validate(new ResetPasswordRequest(), $this->body());
        $this->users->resetPassword((string) $request->token, (string) $request->password);
        $this->response()->setStatusCode(204);
    }

    /**
     * Changes the password, ends every other session, and returns new tokens for this client.
     *
     * @return array<string, mixed>
     */
    public function actionChangePassword(): array
    {
        $request = $this->validate(new ChangePasswordRequest(), $this->body());
        $user = Instance::ensure('user', \yii\web\User::class)->getIdentity();
        if (!$user instanceof User) {
            throw new ApiException(401, AuthError::SessionExpired);
        }
        $this->users->changePassword($user, (string) $request->current_password, (string) $request->password);

        return $this->signIn($user, $request->isCli());
    }

    /**
     * A new session: an access token, and a refresh token in a cookie (or the body, for cli).
     *
     * @return array<string, mixed>
     */
    private function signIn(User $user, bool $cli): array
    {
        $refresh = $this->refreshTokens()->issue($user->id, $this->request()->getUserAgent(), $this->request()->getUserIP());
        $result = $this->accessToken($user);
        if ($cli) {
            $result['refresh_token'] = $refresh->value;
            $result['refresh_expires_at'] = $refresh->expiresAt->format(DATE_ATOM);
        } else {
            $this->cookie()->set($this->response(), $refresh);
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function accessToken(User $user): array
    {
        return Instance::ensure('jwt', JwtIssuer::class)->issue($user->id, $user->token_version)->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    private function body(): array
    {
        $body = $this->request()->getBodyParams();

        return \is_array($body) ? $body : [];
    }

    private function request(): Request
    {
        return Instance::ensure('request', Request::class);
    }

    private function response(): Response
    {
        return Instance::ensure('response', Response::class);
    }

    private function cookie(): RefreshCookie
    {
        return Instance::ensure('refreshCookie', RefreshCookie::class);
    }

    private function refreshTokens(): RefreshTokenService
    {
        return Instance::ensure('refreshTokens', RefreshTokenService::class);
    }
}
