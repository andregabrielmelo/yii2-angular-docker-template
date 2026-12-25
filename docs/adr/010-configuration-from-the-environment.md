# 010. Configuration only from environment variables

Status: Accepted (2026-12-14). Superseded in part by [014](014-env-function-and-dotenv.md): settings are now read with `env()`, and an optional `backend/.env` is loaded.

## Context

Yii apps usually keep settings in `*-local.php` files or a dotenv file next to the code, which differ per machine and end up copied around with secrets in them.

## Decision

Settings come only from environment variables, read with `app\core\helpers\Env` (`string`, `int`, `bool`, `list`). A variable without a default is required: the app refuses to start without it. Development passes them in `compose.yaml` (overridable from `.env`); production in `deploy/compose.prod.yaml` from `deploy/.env`, where the required ones are `${VAR:?}`. `YII_ENV` and `YII_DEBUG` come from the environment too; without them the app runs as production. In production the app refuses the development JWT secret.

## Consequences

- No per-machine PHP files, and nothing secret in the image.
- A new setting goes in three places: `compose.yaml`, `deploy/compose.prod.yaml` and `deploy/env.template`.
- Logs never record request variables, since the environment holds the secrets (except the query string in the error and warning files: [015](015-log-files-beside-stderr.md)).
