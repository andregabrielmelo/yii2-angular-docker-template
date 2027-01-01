# 016. APCu for the cache

Status: Accepted (2026-12-27)

## Context

The cache holds the rate-limit allowance (written on every signed-in request), the RBAC data and, in production, the database schema. As a `FileCache` it read and wrote a file on every request. The Yii guide recommends APCu for a single server, and Redis or Memcached for several. The template runs one `api` container ([001](001-docker-compose.md)).

## Decision

- The web app's cache is `yii\caching\ApcCache` with `useApcu`, shared by the `api` container's PHP-FPM workers. The image installs `apcu`, and `composer.json` requires `ext-apcu`.
- The console and the tests use an `ArrayCache`, since APCu is off in the CLI.

## Consequences

- The cache lives as long as the container. After an out-of-band `bin/yii rbac/sync`, restart `api` to drop the old RBAC data ([deploy/README.md](../../deploy/README.md)).
- Each `api` container has its own cache and its own rate-limit counts. Before running more than one, switch to Redis.
