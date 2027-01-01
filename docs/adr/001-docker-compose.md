# 001. Docker Compose for development and production

Status: Accepted (2026-12-26)

## Context

The stack is PHP-FPM, nginx, Node and PostgreSQL. Installed by hand, every machine ends up with slightly different versions, and production with yet another set.

## Decision

- Development runs in `compose.yaml`: PostgreSQL, Mailpit, `api` (PHP-FPM), nginx and `frontend` (the Angular dev server), with the code bind-mounted. Every port binds to `127.0.0.1`.
- Production runs `deploy/compose.prod.yaml` on one host: `web` (nginx and the built app), `api` (PHP-FPM with the code baked in), a one-shot `migrate` job (migrations and `bin/yii rbac/sync`) and PostgreSQL. A reverse proxy in front terminates TLS.
- CI builds the images, smoke-tests them (`scripts/smoke-test.sh`), and on `main` pushes them tagged with the commit.

## Consequences

- PHP, Composer and `bin/yii` run in the `api` container. Node runs in `frontend`, or on the host with Node 24.
- `scripts/smoke-test.sh` checks the production stack locally the way CI does.
- As written, it runs on one host. The images run unchanged anywhere that runs containers.
