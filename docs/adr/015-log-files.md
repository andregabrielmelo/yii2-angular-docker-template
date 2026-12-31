# 015. Log files on a volume; only the query string is recorded

Status: Accepted (2026-12-26)

## Context

With JSON lines on stderr, finding one kind of line (only errors, only one day) meant filtering `docker compose logs`, and errors came without the request that caused them. Writing both stderr and files doubled every line. Request bodies, cookies and the environment hold passwords, tokens and secrets.

## Decision

- `config/common.php` writes daily files with `app\core\log\FileTarget`, each `runtime/logs/<kind>/<yyyymmdd>_app.log`. The kinds are:
  - `error/` and `warning/`: what went wrong;
  - `request/`: one line per request, from `RequestLoggerBehavior`;
  - `debug/`: warnings in the `debug` category.

  There are no stderr targets.
- Production mounts a `logs` volume at `/app/runtime/logs` in `api` and `migrate`, so the files survive a deploy.
- The error and warning files record `$_GET` and no other request variable. The other targets record none. `ConfigTest` checks this.

## Consequences

- `docker compose logs api` shows only PHP-FPM's own output. Read the files instead.
- No query parameter may carry a secret. If one is ever needed, mask it (`maskVars`).
- Nothing deletes old days: a long-lived server needs a cron job to clear them.
