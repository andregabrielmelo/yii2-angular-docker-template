<?php

declare(strict_types=1);

namespace app\modules\auth\controllers;

use app\core\auth\IssuedRefreshToken;
use app\core\auth\JwtIssuer;
use app\core\auth\RefreshCookie;
use app\core\auth\RefreshTokenService;
use app\core\auth\Rotation;
use app\core\filters\RateLimitFilter;
use app\core\filters\RequireJsonFilter;
use app\core\models\User;
use app\core\openapi\Components;
use app\core\rest\Controller;
use app\core\services\UserService;
use app\modules\auth\requests\ChangePasswordRequest;
use app\modules\auth\requests\EmailRequest;
use app\modules\auth\requests\LoginRequest;
use app\modules\auth\requests\RegisterRequest;
use app\modules\auth\requests\ResetPasswordRequest;
use app\modules\auth\requests\TokenRequest;
use OpenApi\Spec as OAS;
use Override;
use Yii;
use yii\di\Instance;
use yii\web\Request;
use yii\web\Response;
use yii\web\UnauthorizedHttpException;
use yii\web\User as WebUser;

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

    #[OAS\Operation\Post(
        path: '/api/auth/register',
        operationId: 'register',
        summary: 'Create an account',
        description: 'The user is inactive until they follow the link emailed to them.',
        tags: ['auth'],
        requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(ref: '#/components/schemas/RegisterRequest')),
        responses: [
            new OAS\Response(response: 202, description: 'Created; the confirmation email is on its way.'),
            new OAS\Response(response: 422, ref: Components::VALIDATION_FAILED),
            new OAS\Response(response: 429, ref: Components::TOO_MANY_REQUESTS),
        ],
        security: [],
    )]
    public function actionRegister(): void
    {
        $request = $this->validate(new RegisterRequest(), $this->body());
        $this->users->register((string) $request->name, (string) $request->email, (string) $request->password);
        // 202: the account exists but isn't usable until the emailed link is followed.
        $this->response()->setStatusCode(202);
    }

    #[OAS\Operation\Post(
        path: '/api/auth/confirm-email',
        operationId: 'confirmEmail',
        summary: 'Confirm an email address',
        tags: ['auth'],
        requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(ref: '#/components/schemas/TokenRequest')),
        responses: [
            new OAS\Response(response: 204, description: 'The account is active.'),
            new OAS\Response(response: 400, ref: Components::BAD_REQUEST),
            new OAS\Response(response: 422, ref: Components::VALIDATION_FAILED),
            new OAS\Response(response: 429, ref: Components::TOO_MANY_REQUESTS),
        ],
        security: [],
    )]
    public function actionConfirmEmail(): void
    {
        $request = $this->validate(new TokenRequest(), $this->body());
        $this->users->confirmEmail((string) $request->token);
        $this->response()->setStatusCode(204);
    }

    #[OAS\Operation\Post(
        path: '/api/auth/resend-confirmation',
        operationId: 'resendConfirmation',
        summary: 'Send the confirmation link again',
        description: 'Always 202: it does not tell whether the address has an account.',
        tags: ['auth'],
        requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(ref: '#/components/schemas/EmailRequest')),
        responses: [
            new OAS\Response(response: 202, description: 'Sent, if there is an unconfirmed account.'),
            new OAS\Response(response: 422, ref: Components::VALIDATION_FAILED),
            new OAS\Response(response: 429, ref: Components::TOO_MANY_REQUESTS),
        ],
        security: [],
    )]
    public function actionResendConfirmation(): void
    {
        $request = $this->validate(new EmailRequest(), $this->body());
        $this->users->resendConfirmation((string) $request->email);
        $this->response()->setStatusCode(202);
    }

    /**
     * @return array<string, mixed>
     */
    #[OAS\Operation\Post(
        path: '/api/auth/login',
        operationId: 'login',
        summary: 'Sign in',
        description: 'Returns an access token and sets the refresh token cookie (HttpOnly, path /api/auth). After a correct password, 403 with code email_not_confirmed (the email is not confirmed yet) or forbidden (the account is disabled).',
        tags: ['auth'],
        requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(ref: '#/components/schemas/LoginRequest')),
        responses: [
            new OAS\Response(response: 200, description: 'Signed in.', content: new OAS\MediaType\Json(ref: '#/components/schemas/AccessTokenResponse')),
            new OAS\Response(response: 401, ref: Components::UNAUTHORIZED),
            new OAS\Response(response: 403, ref: Components::FORBIDDEN),
            new OAS\Response(response: 422, ref: Components::VALIDATION_FAILED),
            new OAS\Response(response: 429, ref: Components::TOO_MANY_REQUESTS),
        ],
        security: [],
    )]
    public function actionLogin(): array
    {
        $request = $this->validate(new LoginRequest(), $this->body());
        $user = $this->users->authenticate((string) $request->email, (string) $request->password);

        return $this->signIn($user, $request->isCli());
    }

    /**
     * @return array<string, mixed>
     */
    #[OAS\Operation\Post(
        path: '/api/auth/refresh',
        operationId: 'refresh',
        summary: 'Get a new access token',
        description: 'Trades the refresh token (cookie, or body for cli clients) for a new access token and rotates it. The body must be JSON.',
        tags: ['auth'],
        requestBody: new OAS\RequestBody(required: false, content: new OAS\MediaType\Json(ref: '#/components/schemas/RefreshRequest')),
        responses: [
            new OAS\Response(response: 200, description: 'New tokens.', content: new OAS\MediaType\Json(ref: '#/components/schemas/AccessTokenResponse')),
            new OAS\Response(response: 401, ref: Components::UNAUTHORIZED),
            new OAS\Response(response: 415, ref: Components::UNSUPPORTED_MEDIA_TYPE),
        ],
        security: [],
    )]
    public function actionRefresh(): array
    {
        $fromBody = $this->request()->getBodyParam('refresh_token');
        $token = is_string($fromBody) && $fromBody !== '' ? $fromBody : $this->cookie()->read($this->request());
        $rotation = $token === null ? null : $this->refreshTokens()->rotate($token, $this->request()->getUserAgent(), $this->request()->getUserIP());
        $user = $rotation instanceof Rotation ? User::findIdentity($rotation->userId) : null;
        if (!$rotation instanceof Rotation || !$user instanceof User) {
            $this->cookie()->clear($this->response());

            throw new UnauthorizedHttpException(Yii::t('app/error', 'Your session has expired. Sign in again.'));
        }

        $result = $this->accessToken($user);
        if ($rotation->next instanceof IssuedRefreshToken) {
            if (is_string($fromBody) && $fromBody !== '') {
                $result['refresh_token'] = $rotation->next->value;
                $result['refresh_expires_at'] = $rotation->next->expiresAt->format(DATE_ATOM);
            } else {
                $this->cookie()->set($this->response(), $rotation->next);
            }
        }

        return $result;
    }

    #[OAS\Operation\Post(
        path: '/api/auth/logout',
        operationId: 'logout',
        summary: 'Sign out',
        description: 'Revokes the session and clears the cookie. The body must be JSON.',
        tags: ['auth'],
        requestBody: new OAS\RequestBody(required: false, content: new OAS\MediaType\Json(ref: '#/components/schemas/RefreshRequest')),
        responses: [
            new OAS\Response(response: 204, description: 'Signed out.'),
            new OAS\Response(response: 415, ref: Components::UNSUPPORTED_MEDIA_TYPE),
        ],
        security: [],
    )]
    public function actionLogout(): void
    {
        $fromBody = $this->request()->getBodyParam('refresh_token');
        $token = is_string($fromBody) && $fromBody !== '' ? $fromBody : $this->cookie()->read($this->request());
        if ($token !== null) {
            $this->refreshTokens()->revokeFamily($token);
        }
        $this->cookie()->clear($this->response());
        $this->response()->setStatusCode(204);
    }

    #[OAS\Operation\Post(
        path: '/api/auth/forgot-password',
        operationId: 'forgotPassword',
        summary: 'Email a password reset link',
        description: 'Always 202: it does not tell whether the address has an account.',
        tags: ['auth'],
        requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(ref: '#/components/schemas/EmailRequest')),
        responses: [
            new OAS\Response(response: 202, description: 'Sent, if there is an account.'),
            new OAS\Response(response: 422, ref: Components::VALIDATION_FAILED),
            new OAS\Response(response: 429, ref: Components::TOO_MANY_REQUESTS),
        ],
        security: [],
    )]
    public function actionForgotPassword(): void
    {
        $request = $this->validate(new EmailRequest(), $this->body());
        $this->users->requestPasswordReset((string) $request->email);
        $this->response()->setStatusCode(202);
    }

    #[OAS\Operation\Post(
        path: '/api/auth/reset-password',
        operationId: 'resetPassword',
        summary: 'Set a new password from an email link',
        description: 'Ends every session of the user.',
        tags: ['auth'],
        requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(ref: '#/components/schemas/ResetPasswordRequest')),
        responses: [
            new OAS\Response(response: 204, description: 'Password changed; sign in again.'),
            new OAS\Response(response: 400, ref: Components::BAD_REQUEST),
            new OAS\Response(response: 422, ref: Components::VALIDATION_FAILED),
            new OAS\Response(response: 429, ref: Components::TOO_MANY_REQUESTS),
        ],
        security: [],
    )]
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
    #[OAS\Operation\Post(
        path: '/api/auth/change-password',
        operationId: 'changePassword',
        summary: 'Change the password',
        description: 'Ends every other session and returns new tokens for this client.',
        tags: ['auth'],
        requestBody: new OAS\RequestBody(required: true, content: new OAS\MediaType\Json(ref: '#/components/schemas/ChangePasswordRequest')),
        responses: [
            new OAS\Response(response: 200, description: 'Password changed; new tokens.', content: new OAS\MediaType\Json(ref: '#/components/schemas/AccessTokenResponse')),
            new OAS\Response(response: 401, ref: Components::UNAUTHORIZED),
            new OAS\Response(response: 422, ref: Components::VALIDATION_FAILED),
        ],
    )]
    public function actionChangePassword(): array
    {
        $request = $this->validate(new ChangePasswordRequest(), $this->body());
        $user = Instance::ensure('user', WebUser::class)->getIdentity();
        if (!$user instanceof User) {
            throw new UnauthorizedHttpException(Yii::t('app/error', 'Your session has expired. Sign in again.'));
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

        return is_array($body) ? $body : [];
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
