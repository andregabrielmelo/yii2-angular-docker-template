<?php

declare(strict_types=1);

/*
 * Global functions, loaded by Composer's autoloader (composer.json "autoload.files").
 * No function_exists() guard: if a package ever defines one of these too, PHP stops with an
 * error instead of quietly using the other one.
 */

/**
 * The environment variable's value, or null when it isn't set; a variable set to nothing gives "".
 *
 * Reads $_ENV first, where config/constants.php loads backend/.env, then getenv(): Compose, the
 * server, putenv(). Never $_SERVER, which also holds the request's headers.
 */
function env(string $name): ?string
{
    $value = $_ENV[$name] ?? getenv($name);

    return is_string($value) ? $value : null;
}
