# Deploying

`compose.prod.yaml` runs the app on one host with Docker Compose:

| Service | Image | What it does |
| --- | --- | --- |
| `web` | `frontend/Dockerfile`, target `web` | nginx: the built Angular app (falling back to `index.html` for its routes) and `/api` to `api` over FastCGI; security headers, gzip, a year's cache for hashed files |
| `api` | `backend/docker/Dockerfile`, target `prod` | PHP-FPM with the code and its production dependencies baked in, opcache without timestamp checks, a pool of `PHP_FPM_MAX_CHILDREN` workers, run as `www-data` |
| `migrate` | the `api` image, `app-migrate` | On every `up`: migrations and `rbac/sync`. `api` starts only once it succeeds |
| `db` | `postgres:18-alpine` | The database, in the `db-data` volume; no published port |

Only `web` publishes a port, on `127.0.0.1:8080` by default. TLS goes in front of it (below).

## First deploy

On the server, with Docker and Compose v2:

1. Copy `compose.prod.yaml` and `env.template` to a folder of their own, e.g. `/srv/app`.
2. `cp env.template .env` and fill it in. The required values are `APP_URL`, `DB_PASSWORD` (`openssl rand -base64 32`), `JWT_SECRET` (`openssl rand -base64 48`), `MAILER_DSN` and `MAILER_FROM`; Compose refuses to start without them, and the API refuses the development JWT secret. Keep the file on the server only (`chmod 600 .env`).
3. Point `API_IMAGE` and `WEB_IMAGE` at your registry's images. CI pushes each release to `ghcr.io/<owner>/<repo>/api` and `/web` as `:latest` and as its commit; name `latest` (by hand, `docker compose -f deploy/compose.prod.yaml build` and `docker push`, and a tag per release). The packages start private: make them public, or `docker login ghcr.io` on the server with a token that can read them.
4. Start it:

   ```bash
   docker compose -f compose.prod.yaml --env-file .env pull
   docker compose -f compose.prod.yaml --env-file .env up -d --wait
   curl http://127.0.0.1:8080/api/health-check   # "OK"
   ```

5. Sign up in the app, confirm the address, then make yourself the first admin:

   ```bash
   docker compose -f compose.prod.yaml --env-file .env exec api bin/yii user/assign-role you@example.com admin
   ```

## TLS

Put a proxy that terminates TLS in front of `web`, on the same host. With [Caddy](https://caddyserver.com), which gets and renews the certificate itself:

```
app.example.com {
    reverse_proxy 127.0.0.1:8080
    header Strict-Transport-Security "max-age=31536000; includeSubDomains"
}
```

With nginx, [`nginx/example.conf`](nginx/example.conf) is a complete site (TLS from certbot, HSTS, the forwarded headers, and the redirect from HTTP). Traefik works the same way: pass everything to `127.0.0.1:8080`, send `X-Forwarded-For`, and add HSTS. Then set `TRUSTED_PROXIES` to the proxy's address as `web` sees it (with Docker's port mapping, the bridge network's gateway, so `172.16.0.0/12` covers it): nginx then takes the client's address from `X-Forwarded-For`, which the API's logs and rate limits use. Leave it empty while nothing is in front, so a client can't choose its own address.

## Updating

[`server/deploy.sh`](server/deploy.sh), copied next to `compose.prod.yaml` and `.env` (`chmod 755`), pulls and starts what `.env` names: `./deploy.sh` runs `latest`, and `./deploy.sh <commit SHA>` rolls back (or forward) to one published release without changing `.env`, so the next deploy is back on `latest`. If pulling or starting fails, it starts the images that were running before again and exits non-zero. By hand, it's `pull` and `up -d --wait` again. Either way `migrate` runs first; `api` and `web` are replaced once it has succeeded. A migration that already ran stays applied, so write migrations the previous release can live with, or roll them back by hand (`docker compose ... run --rm api bin/yii migrate/down 1`).

The cache (rate-limit counts, RBAC data, the schema) is APCu, in the `api` container's memory ([ADR 016](../docs/adr/016-apcu-cache.md)): each deploy starts it empty. After changing roles or permissions outside a deploy (`bin/yii rbac/sync`), restart `api` so it drops the old RBAC data. Run one `api` container: with more, each keeps its own cache and rate-limit counts, so switch the cache to Redis first.

## Automatic deploys

Once set up, every merge into `main` deploys itself: `images.yml` pushes the tested images, and its `Deploy` job connects to the server over SSH, where the key's forced command is `deploy.sh`. The job is skipped until the repository variable `DEPLOY_HOST` is set. The key can do nothing but deploy: `authorized_keys` gives it `deploy.sh` as its forced command, with `restrict`, and the script accepts nothing but an optional commit SHA.

1. On the server, a `deploy` user who can run Docker owns the app's folder (`sudo install -d -o deploy -g deploy /srv/app`), which holds `compose.prod.yaml`, `.env` and `deploy.sh` (First deploy). For another folder, set it in the forced command below (sshd runs it through the user's shell): `command="APP_DEPLOYMENT=/opt/myapp /opt/myapp/deploy.sh"`.
2. On your machine, make a key used for nothing else: `ssh-keygen -t ed25519 -N '' -C app-deploy -f app-deploy`.
3. On the server, add its public half to `~deploy/.ssh/authorized_keys`:

   ```text
   restrict,command="/srv/app/deploy.sh" ssh-ed25519 AAAA… app-deploy
   ```

4. The host key, so the job trusts only your server: on the server, `echo "app.example.com $(cut -d' ' -f1,2 /etc/ssh/ssh_host_ed25519_key.pub)"`. The first word must be exactly `DEPLOY_HOST`'s value.
5. In the GitHub repository, Settings → Environments → `production`: add the secrets `DEPLOY_SSH_KEY` (the private key file) and `DEPLOY_KNOWN_HOSTS` (the line from step 4). Under Settings → Secrets and variables → Actions → Variables, add `DEPLOY_HOST` (the server's name). Delete the key from your machine.

The job sends the release's `compose.prod.yaml` on standard input. If it differs from the server's, `deploy.sh` prints the difference and stops: copy the new file to the server (and any new variable from `env.template` into `.env`), then run `./deploy.sh`. Don't run `docker compose build` or `up --build` on the server: it has no source, and a failed pull would make Compose try to build.

## PHP settings

The `api` image's settings are in `backend/docker/php/`: `prod.ini` and `fpm-pool-prod.conf`.

- **Workers.** `PHP_FPM_MAX_CHILDREN` (default 10) is the most API requests served at once; the rest wait. Set it to the memory you can give PHP divided by one worker's, after PostgreSQL, nginx and the OS have theirs. Measure a worker under real load (`docker stats`, or `ps -o rss` in the container); `memory_limit` (256M) is the worst case. It must be at least 4 (`pm.max_spare_servers`). Workers are replaced after 500 requests, and a request is stopped after 30 seconds.
- **OPcache** never checks the files, so changed code needs a new container. `deploy.sh`, its rollbacks and `up -d` with a new image all make one; never copy code into a running container.
- **JIT** is off: an API that waits on the database gains little from it. Benchmark real requests before turning it on.

## Day to day

```bash
docker compose -f compose.prod.yaml --env-file .env exec api sh -c 'tail -f runtime/logs/request/*_app.log'   # one line per request, with its status (error/ has server errors, warning/ too; the logs volume)
docker compose -f compose.prod.yaml --env-file .env exec db pg_dump -U app app | gzip > app-$(date +%F).sql.gz   # a backup
```

## Checking the stack

`scripts/smoke-test.sh` (from the repository root) builds both images, starts this stack under the `app-smoke` project with throwaway secrets on port 18090, and checks the app, a deep link, the headers, the cache, signing in, refreshing the token and an authenticated request, then removes it. `--keep` leaves it running.
