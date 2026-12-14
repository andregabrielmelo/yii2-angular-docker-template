<?php

declare(strict_types=1);

namespace common\core\auth;

use DateTimeImmutable;

/**
 * A new refresh token: the value to give the client (once; only its hash is stored) and when
 * it expires.
 */
final readonly class IssuedRefreshToken
{
    public function __construct(
        public string $value,
        public DateTimeImmutable $expiresAt,
    ) {}
}
