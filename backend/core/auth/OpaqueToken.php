<?php

declare(strict_types=1);

namespace app\core\auth;

use Random\RandomException;
use SensitiveParameter;

/**
 * Random tokens for links and cookies (refresh tokens, email confirmation, password reset).
 * The client gets the token; the database keeps only hash().
 */
final class OpaqueToken
{
    /**
     * 256 random bits, hex (64 characters): safe in URLs and cookies as is.
     * @throws RandomException
     */
    public static function generate(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hash(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
