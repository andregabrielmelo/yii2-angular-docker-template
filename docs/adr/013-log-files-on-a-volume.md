# 013. Log files only, on a volume in production; the query string and nothing else

Status: Accepted (2026-12-26)

## Context

Logging JSON lines on stderr for Docker to collect made one kind of line (only errors, only one day) a filter over `docker compose logs`, and an error came without the request that caused it. Writing both stderr and files doubled every line for no reader. Request bodies, cookies and the environment hold passwords, tokens and secrets.

## Decision

- `config/common.php` writes daily files with `app\core\log\FileTarget` (`enableDatePrefix`): `runtime/logs/error/`, `warning/`, `request/` (one line per request, written by `RequestLoggerBehavior`) and `debug/` (warnings under the `debug` category), each `<yyyymmdd>_app.log`. There are no stderr targets.
- `deploy/compose.prod.yaml` mounts a named volume, `logs`, at `/app/runtime/logs` in `api` and `migrate`, so the files survive a deploy.
- The error and warning files record `$_GET`, and no other request variable; every other target records none. The API's query strings carry list parameters only (`page`, `sort`, `q`, `fields`...), never a token. `ConfigTest` checks this.

## Consequences

- `docker compose logs api` shows PHP-FPM's own output only; read `backend/runtime/logs/` in development, and the `logs` volume in production.
- A query parameter that carries a secret must not be added. If one is ever needed, mask it (`maskVars`, `_GET.<name>`).
- The files rotate by size, and nothing deletes old days: clear them with a cron job on a long-lived server.
