# 006. Configuration from environment variables, every one required

Status: Accepted (2026-12-26)

## Context

Yii apps usually keep settings in `*-local.php` files, which differ per machine and end up copied around with secrets in them. Defaults written in the code repeat the ones Compose passes, drift from them, and let a forgotten variable run with a value nobody chose. PHP run outside Compose (a host PHP, an IDE runner) still needs a way to get the variables.

## Decision

- Settings come only from environment variables, read with a global `env(string $name): string` in `backend/GlobalFunctions.php`. It reads `$_ENV`, then `getenv()`, never `$_SERVER` (which also holds request headers), and throws `InvalidConfigException` when the variable isn't set; `""` is a value.
- The code writes no defaults, only casts: `env('APP_NAME')`, `(int) env('ACCESS_TOKEN_TTL')`, `filter_var(env('X'), FILTER_VALIDATE_BOOL)`.
- Every variable is set by `compose.yaml` and `deploy/compose.prod.yaml` (the `x-api-environment` block: defaults as `${VAR:-value}`, the ones production must set as `${VAR:?message}`), and listed in `deploy/env.template` and `backend/.env.example`. The database is one `DB_DSN`, and `DB_TEST_DSN` for the tests, which `tests/_bootstrap.php` copies into `DB_DSN` before the config loads.
- `web/index.php`, `yii` and `tests/_bootstrap.php` load an optional `backend/.env` with `vlucas/phpdotenv` (immutable, read through `getenv()`, written to `$_ENV` only), then define `YII_DEBUG` and `YII_ENV`. A variable already set always wins over the file, and `.dockerignore` keeps the file out of the images.
- There are no `*-local.php` files. In production the app refuses the development `JWT_SECRET`.

## Consequences

- A missing variable stops the app the first time it is read, with its name in the message. Settings a factory needs are read as the configuration loads, so they fail at startup.
- A new setting goes in the four files above, or the app fails where it is read.
- Malformed values aren't rejected: `(int) "15m"` is `15`. Keep the values in the Compose files and the templates well formed.
- `$_ENV` may hold secrets, so log targets record no request or environment variables ([013](013-log-files-on-a-volume.md)).
