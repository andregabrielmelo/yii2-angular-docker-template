<?php

declare(strict_types=1);

namespace common\core\auth;

/**
 * The result of using a refresh token: whose it is, and the token that replaces it. $next is
 * null when the token had just been rotated by a concurrent request (the grace window): the
 * client already has its successor, so it only needs a new access token.
 */
final readonly class Rotation
{
    public function __construct(
        public int $userId,
        public ?IssuedRefreshToken $next,
    ) {}
}
