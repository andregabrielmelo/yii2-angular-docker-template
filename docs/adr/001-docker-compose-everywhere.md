# 001. Docker Compose for development and production

Status: Accepted (2026-12-26)

## Context

The stack has PHP-FPM, nginx, Node and PostgreSQL. Installing them on each machine gives each developer a slightly different version of each, and production another.

## Decision

- Development runs entirely in Docker Compose (`compose.yaml`): PostgreSQL, Mailpit, PHP-FPM (`api`), nginx, and the Angular dev server (`frontend`), with the code bind-mounted. Every port binds to `127.0.0.1`.
- Production runs `deploy/compose.prod.yaml` on one host: the `web` image (nginx and the built app), the `api` image (PHP-FPM with the code baked in), a one-shot `migrate` job (migrations and `./yii rbac/sync`), and PostgreSQL. TLS is a reverse proxy's job.
- CI builds the images, smoke-tests the stack (`scripts/smoke-test.sh`), and on `main` pushes them to a registry tagged with the commit.

## Consequences

- PHP, Composer and `./yii` run in the `api` container; Node in `frontend` (or on the host with Node 24).
- One host is the limit as written; the images run unchanged on anything that runs containers, when a project outgrows it.
- `scripts/smoke-test.sh` checks the production stack locally the way CI does.
