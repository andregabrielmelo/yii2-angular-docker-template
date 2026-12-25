# 014. Settings read with env(), and an optional backend/.env

Status: Accepted (2026-12-25); superseded in part by [020](020-required-environment-variables.md) (no defaults in the code, no `config/constants.php`). Supersedes part of [010](010-configuration-from-the-environment.md): the `Env` helper and "no dotenv".

## Context

ADR 010 read settings through `app\core\helpers\Env` (`string`, `int`, `bool`, `list`, throwing on a missing required variable) and had no dotenv file. That made PHP outside Compose (a host PHP, an IDE runner) need every variable exported by hand. The typed helper was also more API than reading a variable needs.

## Decision

- Settings are read with a global `env(string $name): ?string` in `backend/GlobalFunctions.php` (Composer `autoload.files`). It returns the variable or `null`, and `""` for a variable set to nothing. It reads `$_ENV`, then `getenv()`, and never `$_SERVER`, which also holds request headers.
- `config/constants.php`, which every entry point and both test/PHPStan bootstraps load, reads an optional `backend/.env` with `vlucas/phpdotenv`:
  - The repository is immutable, and it reads through `getenv()`. A variable that is already set (by Compose, the server or the shell) always wins over the file.
  - It writes to `$_ENV` only, never with `putenv()`, which isn't thread-safe.
  - A missing file is fine. `backend/.env.example` lists the variables, and `.dockerignore` keeps `.env` out of the images.
- Defaults, casts and required checks are written where each setting is read:
  - `env('APP_NAME') ?? 'App'`
  - `(int) (env('DB_PORT') ?? 5432)`
  - `filter_var(env('YII_DEBUG') ?? '0', FILTER_VALIDATE_BOOL)`
  - `env('JWT_SECRET') ?? throw new InvalidConfigException(...)`
- The rest of 010 stands. Compose passes the variables in development and production, the required ones are `${VAR:?}` in `deploy/compose.prod.yaml`, there are no `*-local.php` files, and the development JWT secret is refused in production.

## Consequences

- PHP runs outside Compose with a copied `backend/.env`; inside Compose the file changes nothing that Compose sets.
- Malformed values are no longer rejected. `(int) "15m"` is `15`, and a boolean other than 1/true/yes/on is `false`. Keep the values in `compose.yaml` and `deploy/env.template` well formed.
- A required setting fails only where its `?? throw` is. `config/common.php` checks `JWT_SECRET` and `DB_*` as the app starts, and a new required setting needs its own `?? throw`.
- `$_ENV` may hold secrets from `backend/.env`, so log targets keep `logVars` empty (`JsonStreamTarget`; the error and warning files record `$_GET` only, [015](015-log-files-beside-stderr.md)).
- A new global function goes in `GlobalFunctions.php`, with no `function_exists()` guard, so a clash with a package fails loudly.
