<?php

declare(strict_types=1);

namespace common\core\auth;

/**
 * Random tokens for links and cookies (refresh tokens, email confirmation, password reset).
 * The client gets the token; the database keeps only hash().
 */
final class OpaqueToken
{
    /**
     * 256 random bits, base64url (43 characters).
     */
    public static function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
