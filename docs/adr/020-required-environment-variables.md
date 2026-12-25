# 020. Every environment variable is required, and the entry points load backend/.env

Status: Accepted (2026-12-25). Supersedes part of [014](014-env-function-and-dotenv.md): the defaults written where a setting is read, and `config/constants.php`.

## Context

ADR 014 wrote each setting's default where it was read (`env('APP_NAME') ?? 'App'`) and a required check only on some (`env('JWT_SECRET') ?? throw ...`). Compose already passes every setting with its value, so the code defaults only repeated them, could drift from them, and let a forgotten variable run with a value nobody chose. `config/constants.php` and `config/bootstrap.php` were two small files every entry point required just to define `YII_DEBUG`/`YII_ENV` and an alias the applications set anyway.

## Decision

- `env(string $name): string` throws `InvalidConfigException` when the variable isn't set; `""` is still a value. The code writes no defaults: `env('APP_NAME')`, `(int) env('ACCESS_TOKEN_TTL')`, `filter_var(env('AUTH_COOKIE_SECURE'), FILTER_VALIDATE_BOOL)`.
- Every variable the app reads is set by `compose.yaml`, `deploy/compose.prod.yaml` (the `x-api-environment` block, defaults as `${VAR:-value}`, required ones as `${VAR:?message}`) and listed in `deploy/env.template` and `backend/.env.example`.
- The database is one `DB_DSN` (`pgsql:host=db;port=5432;dbname=app`), and `DB_TEST_DSN` for the tests, instead of `DB_HOST`, `DB_PORT`, `DB_NAME` and `DB_TEST_NAME`.
- `web/index.php`, `yii` and `tests/_bootstrap.php` load the optional `backend/.env` themselves (as 014 describes), then define `YII_DEBUG` and `YII_ENV` from `env()`. `config/constants.php` and `config/bootstrap.php` are gone: the applications set `@app` from their `basePath`.

## Consequences

- A missing variable stops the app the first time it is read, with its name in the message.
- A new setting needs an entry in each of the four files above, or the app fails where it is read.
- The three entry points repeat the dotenv lines; PHPStan never runs the configuration, so its bootstrap doesn't load the file.
