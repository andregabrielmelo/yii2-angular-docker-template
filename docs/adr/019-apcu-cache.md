# 019. APCu for the cache

Status: Accepted (2026-12-27)

## Context

The `cache` component holds the rate-limit allowance (written on every signed-in request), the RBAC data and, in production, the database schema. It was a `FileCache` in `runtime/`: a file read and written per request. The Yii guide calls APCu "the fastest one when dealing with cache in a centralized thick application (e.g. one server, no dedicated load balancers)", and Memcached or Redis the choice for a distributed one. The template runs one `api` container ([001](001-docker-compose-everywhere.md)).

## Decision

- The web app's cache is `yii\caching\ApcCache` with `useApcu`, in the shared memory of the `api` container's PHP-FPM workers. The image installs the `apcu` extension; `composer.json` requires `ext-apcu`.
- The console's cache is an `ArrayCache` (APCu is off in the CLI, and a command's memory isn't the pool's); the tests' is an `ArrayCache` too.

## Consequences

- The cache lives as long as the container: each deploy starts it empty, and after an out-of-band `./yii rbac/sync` restart `api` to drop the old RBAC data ([deploy/README.md](../../deploy/README.md)).
- Each `api` container has its own cache and its own rate-limit counts. Before running more than one, switch the cache to Redis (`yiisoft/yii2-redis` and a `redis` service).
