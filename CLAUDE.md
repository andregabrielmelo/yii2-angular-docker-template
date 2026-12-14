# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A project template: an **Angular** frontend and a **Yii2 REST API** (PHP) on **PostgreSQL**, run locally and in production with **Docker Compose**. New projects start from it, so everything in it should be generic: no product features, no company-specific code.

[`PLAN.md`](PLAN.md) is the source of truth while the template is being built: where each part comes from (the Cartly frontend, yii2-app-advanced, forecho/yii2-rest-api, seonsfenix's `api/core`), the settled decisions (section 1), the target layout (section 2) and the build order (section 10). Read it before adding anything, and keep it up to date when a decision changes.

**Current state: phase 1, the repository skeleton.** Only the development Compose stack exists (`db`, `mailpit`). `backend/`, `frontend/`, `deploy/` and `.github/` arrive in later phases.

## Commands

```bash
docker compose up -d              # start the stack (reads .env; every variable has a default)
docker compose ps                 # db should report "healthy"
docker compose logs -f db
docker compose exec db psql -U app app        # a psql shell (app_test for the test database)
docker compose down --volumes     # stop and delete the database; the init scripts run again on next start
```

## Layout

- `compose.yaml`: the development stack. Every port binds to `127.0.0.1`. Settings come from `.env` (`.env.example` lists them, with the same defaults as `compose.yaml`).
- `docker/postgres/initdb/`: runs once on an empty volume; creates `<DB_NAME>_test` and the `unaccent` extension. Migrations must also create any extension they rely on (`IF NOT EXISTS`), since production servers don't run these scripts.
- PostgreSQL is pinned to major 18 (`postgres:18-alpine`); its data volume mounts `/var/lib/postgresql`, not `.../data`, as the 18+ images expect.

## Conventions

- Line endings are LF everywhere (`.gitattributes`, `.editorconfig`); PHP uses four-space indents, everything else two.
- Never commit `.env` or real credentials. Development defaults (`app`/`app`) are fine in `compose.yaml` and `.env.example`; production secrets only ever come from the environment.

## Git workflow

### Branching: Gitflow

This project follows [Gitflow](https://www.atlassian.com/git/tutorials/comparing-workflows/gitflow-workflow):

- `main`: released, production-ready history only. Never commit to it directly.
- `develop`: the integration branch for the next release.
- `feature/<short-kebab-name>` (e.g. `feature/backend-skeleton`): new work. Branch it from `develop` and open its PR back into `develop`.
- `release/<version>`: branched from `develop` to stabilize a release. Merge it into `main` (tagged) and back into `develop`.
- `hotfix/<short-name>`: branched from `main` for urgent production fixes. Merge it into `main` (tagged) and back into `develop`.

Never commit on `main` or `develop` directly. Start a correctly-prefixed branch first. Each phase of `PLAN.md` is one feature branch and one PR into `develop`.

### Commits: Conventional Commits

Every commit message follows [Conventional Commits 1.0.0](https://www.conventionalcommits.org/en/v1.0.0/):

```
<type>[optional scope][!]: <description>

[optional body]

[optional footer(s)]
```

- Types: `feat`, `fix`, `docs`, `style`, `refactor`, `perf`, `test`, `build`, `ci`, `chore`, `revert`.
- Scopes are optional and name the area touched: `backend`, `frontend`, `auth`, `docker`, `docs`, `ci`, and so on.
- The description is imperative, lowercase, and has no trailing period.
- Mark breaking changes with `!` after the type/scope and a `BREAKING CHANGE:` footer.
- Prefer several small, focused commits, each of which builds, over one large commit.
