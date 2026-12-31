# Deploying

`compose.prod.yaml` runs the app on one host with Docker Compose:

| Service | Image | What it does |
| --- | --- | --- |
| `web` | `frontend/Dockerfile`, target `web` | nginx: the built Angular app (falling back to `index.html` for its routes) and `/api` to `api` over FastCGI; security headers, gzip, a year's cache for hashed files |
| `api` | `backend/docker/Dockerfile`, target `prod` | PHP-FPM with the code and its production dependencies baked in, opcache without timestamp checks, run as `www-data` |
| `migrate` | the `api` image, `app-migrate` | On every `up`: migrations and `rbac/sync`. `api` starts only once it succeeds |
| `db` | `postgres:18-alpine` | The database, in the `db-data` volume; no published port |

Only `web` publishes a port, on `127.0.0.1:8080` by default. TLS goes in front of it (below).

## First deploy

On the server, with Docker and Compose v2:

1. Copy `compose.prod.yaml` and `env.template` to a folder of their own, e.g. `/srv/app`.
2. `cp env.template .env` and fill it in. The required values are `APP_URL`, `DB_PASSWORD` (`openssl rand -base64 32`), `JWT_SECRET` (`openssl rand -base64 48`), `MAILER_DSN` and `MAILER_FROM`; Compose refuses to start without them, and the API refuses the development JWT secret. Keep the file on the server only (`chmod 600 .env`).
3. Point `API_IMAGE` and `WEB_IMAGE` at your registry's images, tagged per release (CI builds and pushes them; by hand, `docker compose -f deploy/compose.prod.yaml build` and `docker push`).
4. Start it:

   ```bash
   docker compose -f compose.prod.yaml --env-file .env pull
   docker compose -f compose.prod.yaml --env-file .env up -d --wait
   curl http://127.0.0.1:8080/api/health-check   # "OK"
   ```

5. Sign up in the app, confirm the address, then make yourself the first admin:

   ```bash
   docker compose -f compose.prod.yaml --env-file .env exec api ./yii user/assign-role you@example.com admin
   ```

## TLS

Put a proxy that terminates TLS in front of `web`, on the same host. With [Caddy](https://caddyserver.com), which gets and renews the certificate itself:

```
app.example.com {
    reverse_proxy 127.0.0.1:8080
    header Strict-Transport-Security "max-age=31536000; includeSubDomains"
}
```

nginx or Traefik work the same way: pass everything to `127.0.0.1:8080`, send `X-Forwarded-For`, and add HSTS. Then set `TRUSTED_PROXIES` to the proxy's address as `web` sees it (with Docker's port mapping, the bridge network's gateway, so `172.16.0.0/12` covers it): nginx then takes the client's address from `X-Forwarded-For`, which the API's logs and rate limits use. Leave it empty while nothing is in front, so a client can't choose its own address.

## Updating

Set the new tags in `.env`, then `pull` and `up -d --wait` again. `migrate` runs first; `api` and `web` are replaced once it has succeeded. To roll back, put the previous tags back. A migration that already ran stays applied, so write migrations the previous release can live with, or roll them back by hand (`docker compose ... run --rm api ./yii migrate/down 1`).

The cache (rate-limit counts, RBAC data, the schema) is APCu, in the `api` container's memory ([ADR 016](../docs/adr/016-apcu-cache.md)): each deploy starts it empty. After changing roles or permissions outside a deploy (`./yii rbac/sync`), restart `api` so it drops the old RBAC data. Run one `api` container: with more, each keeps its own cache and rate-limit counts, so switch the cache to Redis first.

## Day to day

```bash
docker compose -f compose.prod.yaml --env-file .env exec api sh -c 'tail -f runtime/logs/request/*_app.log'   # one line per request, with its status (error/ has server errors, warning/ too; the logs volume)
docker compose -f compose.prod.yaml --env-file .env exec db pg_dump -U app app | gzip > app-$(date +%F).sql.gz   # a backup
```

## Checking the stack

`scripts/smoke-test.sh` (from the repository root) builds both images, starts this stack under the `app-smoke` project with throwaway secrets on port 18090, and checks the app, a deep link, the headers, the cache, signing in, refreshing the token and an authenticated request, then removes it. `--keep` leaves it running.
