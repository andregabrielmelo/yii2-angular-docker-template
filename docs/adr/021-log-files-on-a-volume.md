# 021. Log files only, on a volume in production

Status: Accepted (2026-12-25). Supersedes part of [015](015-log-files-beside-stderr.md): the stderr targets and `runtime/logs/openapi.log`.

## Context

ADR 015 wrote every log line twice: as JSON on stderr (`JsonStreamTarget`) and to daily files. Nobody read the stderr copy that the files didn't already give, and in production the files were lost with each container. swagger-php's messages also had a file of their own, though its warnings already reach the warning file.

## Decision

- The log targets are the daily files only (`runtime/logs/error/`, `warning/`, `request/`, `debug/`, each `<yyyymmdd>_app.log`). `JsonStreamTarget` and the `openapi` target are gone.
- `deploy/compose.prod.yaml` mounts a named volume, `logs`, at `/app/runtime/logs` in `api` and `migrate`, so the files survive a deploy.
- What 015 decided about request variables stands: `$_GET` in the error and warning files, nothing else anywhere.

## Consequences

- `docker compose logs api` shows PHP-FPM's own output only; read `backend/runtime/logs/` in development, and the `logs` volume (`docker compose exec api tail -f runtime/logs/request/<yyyymmdd>_app.log`) in production.
- The files still rotate only by size, and nothing deletes old days: clear them with a cron job on a long-lived server.
