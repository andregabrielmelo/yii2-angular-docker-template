# 003. Configuration from environment variables, every one required

Status: Accepted (2026-12-26)

## Context

Yii apps usually keep settings in `*-local.php` files, which differ per machine and get copied around with secrets in them. Defaults written in the code repeat the ones Compose passes and drift away from them. They also let a forgotten variable run with a value nobody chose.

## Decision

- Settings come only from environment variables, read with `env(string $name): string` (`backend/src/GlobalFunctions.php`). It reads `$_ENV`, then `getenv()`, never `$_SERVER` (which also holds request headers), and throws `InvalidConfigException` when the variable isn't set. An empty string counts as a value.
- The code writes no defaults, only casts: `(int) env('ACCESS_TOKEN_TTL')`, `filter_var(env('X'), FILTER_VALIDATE_BOOL)`.
- Every variable is set in `compose.yaml` and in `deploy/compose.prod.yaml` (whose `x-api-environment` block marks the ones production must set with `${VAR:?message}`), and listed in `deploy/env.template` and `backend/.env.example`. The database is one `DB_DSN`, and `DB_TEST_DSN` for the tests.
- The entry points load an optional `backend/.env` (phpdotenv, immutable, written to `$_ENV` only) for PHP run outside Compose. A variable that is already set wins over the file, and `.dockerignore` keeps the file out of the images.
- There are no `*-local.php` files. In production the app refuses the development `JWT_SECRET`.

## Consequences

- A missing variable stops the app, and the message names it. Settings that factories need are read when the configuration loads, so they fail at startup.
- Malformed values aren't rejected (`(int) "15m"` is `15`), so keep the templates well formed.
- `$_ENV` may hold secrets, so no log target records it ([015](015-log-files.md)).
