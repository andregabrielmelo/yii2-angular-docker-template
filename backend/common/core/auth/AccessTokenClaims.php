<?php

declare(strict_types=1);

namespace common\core\auth;

/**
 * What a valid access token says: whose it is, and the user's token version when it was issued.
 */
final readonly class AccessTokenClaims
{
    public function __construct(
        public string $userId,
        public int $tokenVersion,
    ) {}
}
