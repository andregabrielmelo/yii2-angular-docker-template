<?php

declare(strict_types=1);

/*
 * Global functions, loaded by Composer's autoloader (composer.json "autoload.files").
 * No function_exists() guard: if a package ever defines one of these too, PHP stops with an
 * error instead of quietly using the other one.
 */

use yii\base\InvalidConfigException;

/**
 * The environment variable's value; a variable set to nothing gives "".
 *
 * Every variable the app reads is required: compose.yaml and deploy/compose.prod.yaml set them
 * all (backend/.env when PHP runs outside Compose), so there are no defaults in the code.
 * Reads $_ENV first, where the entry points load backend/.env, then getenv(): Compose, the
 * server, putenv(). Never $_SERVER, which also holds the request's headers.
 *
 * @SuppressWarnings("PHPMD.Superglobals") $_ENV is where the dotenv loader writes
 *
 * @throws InvalidConfigException when the variable isn't set
 */
function env(string $name): string
{
    $value = $_ENV[$name] ?? getenv($name);

    return is_string($value) ? $value : throw new InvalidConfigException("The environment variable $name is not set.");
}
