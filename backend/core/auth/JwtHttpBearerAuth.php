<?php

declare(strict_types=1);

namespace app\core\auth;

use Lcobucci\JWT\UnencryptedToken;
use Override;
use Yii;
use yii\filters\auth\HttpBearerAuth;
use yii\web\IdentityInterface;
use yii\web\Request;
use yii\web\Response;
use yii\web\UnauthorizedHttpException;
use yii\web\User;

/**
 * Authenticates a request by its `Authorization: Bearer <JWT>` header, after sizeg/yii2-jwt's
 * filter: the `jwt` component verifies the token, and the verified token (an UnencryptedToken,
 * not the string) goes to User::loginByAccessToken(), so the identity class reads its claims
 * without parsing it again.
 *
 * No header means a guest. A header with a bad token, or one whose user isn't found, is a 401,
 * even on an optional action.
 */
final class JwtHttpBearerAuth extends HttpBearerAuth
{
    /**
     * @param User<IdentityInterface> $user
     * @param Request $request
     * @param Response $response
     *
     * @throws UnauthorizedHttpException
     */
    #[Override]
    public function authenticate($user, $request, $response): ?IdentityInterface
    {
        $header = $request->getHeaders()->get($this->header);
        if (!is_string($header) || preg_match($this->pattern, $header, $matches) !== 1) {
            return null;
        }

        $token = Yii::$app->jwt->loadToken($matches[1]);
        $identity = $token instanceof UnencryptedToken ? $user->loginByAccessToken($token, self::class) : null;
        if ($identity === null) {
            $this->challenge($response);
            $this->handleFailure($response);
        }

        return $identity;
    }
}
