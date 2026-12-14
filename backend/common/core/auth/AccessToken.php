<?php

declare(strict_types=1);

namespace common\core\auth;

/**
 * A signed access token (JWT) and how long it is valid, as the API returns it.
 */
final readonly class AccessToken
{
    public function __construct(
        public string $value,
        public int $expiresIn,
    ) {}

    /**
     * @return array{access_token: string, token_type: string, expires_in: int}
     */
    public function toArray(): array
    {
        return ['access_token' => $this->value, 'token_type' => 'Bearer', 'expires_in' => $this->expiresIn];
    }
}
