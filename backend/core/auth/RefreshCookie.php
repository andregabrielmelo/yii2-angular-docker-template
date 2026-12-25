<?php

declare(strict_types=1);

namespace app\core\auth;

use DateTimeImmutable;
use yii\base\Component;
use yii\web\Cookie;
use yii\web\Request;
use yii\web\Response;

use function is_string;

/**
 * The cookie the browser keeps its refresh token in: HttpOnly (scripts can't read it),
 * SameSite=Strict, and only sent to the auth endpoints ($path). $secure is off only for
 * plain-HTTP development.
 */
final class RefreshCookie extends Component
{
    public string $name = 'refresh_token';
    public string $path = '/api/auth';
    public bool $secure = true;

    public function read(Request $request): ?string
    {
        $value = $request->getCookies()->getValue($this->name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function set(Response $response, IssuedRefreshToken $token): void
    {
        $response->getCookies()->add($this->cookie($token->value, $token->expiresAt->getTimestamp()));
    }

    public function clear(Response $response): void
    {
        $response->getCookies()->add($this->cookie('', new DateTimeImmutable('-1 day')->getTimestamp()));
    }

    private function cookie(string $value, int $expire): Cookie
    {
        return new Cookie([
            'name' => $this->name,
            'value' => $value,
            'expire' => $expire,
            'path' => $this->path,
            'secure' => $this->secure,
            'httpOnly' => true,
            'sameSite' => Cookie::SAME_SITE_STRICT,
        ]);
    }
}
