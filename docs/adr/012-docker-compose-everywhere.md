# 012. Docker Compose for development and production

Status: Accepted (2026-12-14)

## Context

The stack has PHP-FPM, nginx, Node and PostgreSQL. Installing them on each machine gives each developer a slightly different version of each, and production another.

## Decision

Development runs entirely in Docker Compose (`compose.yaml`): PostgreSQL, Mailpit, PHP-FPM, nginx, and the Angular dev server, with the code bind-mounted. Production runs `deploy/compose.prod.yaml` on one host: the `web` image (nginx and the built app), the `api` image (PHP-FPM with the code baked in), a one-shot `migrate` job, and PostgreSQL. TLS is a reverse proxy's job. CI builds the images, smoke-tests the stack, and pushes them to a registry tagged with the commit.

## Consequences

- PHP, Composer and `./yii` run in the `api` container; Node in `frontend`.
- One host is the limit as written; the images run unchanged on anything that runs containers, when a project outgrows it.
- `scripts/smoke-test.sh` checks the production stack locally the way CI does.
