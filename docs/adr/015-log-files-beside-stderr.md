# 015. Log files beside stderr, with the query string on errors

Status: Accepted (2026-12-25); superseded in part by [021](021-log-files-on-a-volume.md) (no stderr targets, a volume in production). Amends [010](010-configuration-from-the-environment.md) and [014](014-env-function-and-dotenv.md) on request variables in logs.

## Context

The API logged only JSON lines on stderr (`JsonStreamTarget`), collected by Docker. Reading one kind of line (only errors, only one day) meant filtering `docker compose logs`. An error also came without the request that caused it, beyond its request id and the request line.

## Decision

- Besides the stderr targets, `config/common.php` writes the same lines to files with `app\core\log\FileTarget`, one a day per kind (`enableDatePrefix`): `runtime/logs/error/`, `warning/`, `request/` (the request category) and `debug/` (warnings under the `debug` category), each as `<yyyymmdd>_app.log`. swagger-php's messages go to `runtime/logs/openapi.log`.
- The error and warning files record `$_GET`, and no other request variable. The API's query strings carry list parameters only (`page`, `sort`, `q`, `fields`, ...), never a token: tokens travel in the body, a header or a cookie.
- Every other target keeps `logVars` empty. `$_SERVER` and `$_ENV` hold the secrets, `$_COOKIE` the refresh token, and `$_POST` is empty for a JSON API (the body is in the request's body params).

## Consequences

- stderr stays the record. In production `runtime/` has no volume, so the files are lost when the container is replaced; mount one to keep them.
- A query parameter that carries a secret must not be added. If one is ever needed, mask it in the error and warning targets (`maskVars`, `_GET.<name>`).
- The files rotate by size (`maxFileSize`), and nothing deletes old days: clear `runtime/logs/` by hand or with a cron job on a long-lived server.
