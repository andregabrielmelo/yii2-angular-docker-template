# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A project template: an **Angular** frontend and a **Yii2 REST API** (PHP) on **PostgreSQL**, run locally and in production with **Docker Compose**. New projects start from it, so everything in it should be generic: no product features, no company-specific code.

[`PLAN.md`](PLAN.md) records how the template was built: where each part comes from (the Cartly frontend, yii2-app-advanced, forecho/yii2-rest-api, seonsfenix's `api/core`), the settled decisions (section 1), the target layout (section 2) and the build order (section 10). The decisions themselves live in [`docs/adr/`](docs/adr/README.md): a new or changed decision gets an ADR.

**Current state: the template is complete (phases 1 to 9).** The development stack runs `db`, `mailpit`, the Yii2 API (`api` + `nginx`) and the Angular dev server (`frontend`, ported from Cartly): the `core` layer (errors in Yii's shape with the field errors (ADR 011), request IDs and daily log files, base `ActiveRecord`/`ActiveController`/`SearchModel`, a JWT access token (no refresh tokens for now: ADR 013)), auth (`/api/v1/auth/*`) and users (`/api/v1/users`, `/api/v1/users/me`) with roles and permissions, all covered by PHPUnit tests (ADR 008) (there is no OpenAPI description for now: ADR 010); the Angular app at <http://localhost:4200> covers sign-in and the account pages, the profile and the users admin. Production runs `deploy/compose.prod.yaml` (images: `backend/docker/Dockerfile` target `prod`, `frontend/Dockerfile` target `web`), checked end to end by `scripts/smoke-test.sh`. CI is in `.github/` (below). [`docs/`](docs/README.md) has getting started, the step-by-step feature guide and the ADRs; [`USAGE.md`](USAGE.md) every command; `scripts/rename-template.sh` turns a copy into a named project.

## Commands

```bash
docker compose up -d              # start the stack (reads .env; every variable has a default)
docker compose ps                 # db should report "healthy"
curl localhost:8080/api/health-check
docker compose logs -f api        # PHP-FPM's output; the app logs to backend/runtime/logs/
docker compose exec api composer check        # validate + normalize + PSR-4 + PHP-CS-Fixer + PHPStan (level 8) + PHPMD + Rector + composer deps; must pass
docker compose exec api composer cs:fix       # fix code style
git config core.hooksPath .githooks          # opt in to the pre-commit hook: PHP-CS-Fixer on the staged PHP files (ADR 020)
docker compose exec api composer test         # migrate the test database (tests/bin/yii), then run the Unit and Functional suites; must pass
docker compose exec api vendor/bin/phpunit --filter ActiveControllerTest   # one class or test (--testsuite Unit for a suite)
docker compose exec api bin/yii migrate       # also runs when the api container starts
docker compose exec api bin/yii migrate/create 'app\migrations\CreatePostTable' # a table with the core columns
docker compose exec api bin/yii gii/model --tableName=post --modelClass=Post --ns='app\domain\posts\models' --queryNs='app\domain\posts\queries'
docker compose exec api bin/yii rbac/sync     # write the Role/Permission enums to the RBAC tables (also on start)
docker compose exec db psql -U app app        # a psql shell (app_test for the test database)
docker compose exec frontend npm test         # Vitest; also npm run lint, npm run format:check, npm run build
docker compose down --volumes     # stop and delete the database; the init scripts run again on next start
scripts/smoke-test.sh             # build the production images, start deploy/compose.prod.yaml as app-smoke (port 18090), check it, remove it
```

## Layout

- `compose.yaml`: the development stack. Every port binds to `127.0.0.1`. Settings come from `.env` (`.env.example` lists them, with the same defaults as `compose.yaml`).
- `docker/postgres/initdb/`: runs once on an empty volume; creates `<DB_NAME>_test` and the `unaccent` extension. Migrations must also create any extension they rely on (`IF NOT EXISTS`), since production servers don't run these scripts.
- `frontend/`: the Angular app, ported from Cartly's (`core/`, `shared/`, `features/<feature>/`). [`frontend/README.md`](frontend/README.md) describes the layout, the session and the error handling. Node commands run in the `frontend` container (or on the host with Node 24); `node_modules` is a Compose volume.
- `docs/`: getting started, [Adding a feature, step by step](docs/adding-a-feature.md) (follow it for new resources), [PHP and Yii 2 conventions](docs/php-conventions.md), [Stack and references](docs/references.md) (each part's version and official docs: check them, not memory), the ADRs. `USAGE.md`: every command. `AGENTS.md`: the rules (`.claude/` has the path-scoped rules and the PHP-CS-Fixer hook; `.cursor/rules/` and `.github/copilot-instructions.md` point to the rules). `scripts/`: `smoke-test.sh`, and `rename-template.sh` (deletes itself once run).
- `deploy/`: production. `compose.prod.yaml` (`web`, `api`, the one-shot `migrate`, `db`), `env.template` (every setting; required ones have no value), and [`deploy/README.md`](deploy/README.md) (first deploy, TLS, updates, backups). The `web` image's nginx config is in `frontend/docker/nginx/`.
- `backend/`: the Yii2 API, one application in the pds/skeleton layout, with a web and a console entry point (ADR 005): `src/` (every class, `@app`: `controllers/`, `modules/v1/<feature>/` (the endpoints, served under `/api/v1/`: ADR 009), `core/` (the framework layer), `domain/<feature>/` (the features' models, queries, services, enums..., a subfolder per kind: ADR 005), `commands/`, `migrations/`), `config/`, `public/` (the web root, `index.php`), `bin/yii` (the console), `resources/` (mail views, pt-BR messages, the migration and Gii templates), `tests/` (`config.php` is the test app), `tools/` (a PHP-CS-Fixer fixer, PHPStan's bootstrap and `config.php`), `docker/` (the PHP image, the dev nginx config). [`backend/README.md`](backend/README.md) describes each folder.
- PostgreSQL is pinned to major 18 (`postgres:18-alpine`); its data volume mounts `/var/lib/postgresql`, not `.../data`, as the 18+ images expect.

## Rules

The rules (backend, frontend, security, tests, style, "done", and how agents work) are in `AGENTS.md`, imported here:

@AGENTS.md

[`.claude/rules/`](.claude/rules/) adds short rules that load with matching files, and a hook in `.claude/settings.json` runs PHP-CS-Fixer on each PHP file you edit. [`docs/adding-a-feature.md`](docs/adding-a-feature.md) walks through a complete feature, and [`docs/adr/`](docs/adr/) records the decisions behind the design.

## CI (`.github/workflows/`)

`backend.yml` (job `Backend`) runs the same commands as above in `compose.yaml`'s `api` and `db` containers: `composer check`, `composer audit --locked`, `composer test`. `frontend.yml` (`Frontend`): `format:check`, `lint`, `npm test`, the build. `images.yml` (`Images`) runs `scripts/smoke-test.sh` and, on `main`, pushes the tested images to `ghcr.io/<owner>/<repo>/{api,web}` as `:<sha>` and `:latest`, then, once the `DEPLOY_HOST` variable is set, its `Deploy` job runs `deploy/server/deploy.sh` on the server over SSH. These three run on pushes to `main`/`develop` and PRs into them that touch their part (path filters), and by hand (`workflow_dispatch`). `pr-conventions.yml` checks the branch name and target and every commit message (rules below); `secret-scan.yml` runs gitleaks over the whole history; `codeql.yml` scans the TypeScript and the workflows. Every `uses:` is pinned to a commit SHA with a `# vX.Y.Z` comment; keep that form. Values from a PR reach a script through `env:`, never `${{ }}` inside `run:`. Dependabot opens weekly, grouped PRs into `develop` (Composer, npm, actions, base images, Compose images; never a major base image or PostgreSQL, nor PHP 8.6 yet), which is why the Dockerfiles write their versions in the `FROM` lines. [`.github/workflows/README.md`](.github/workflows/README.md) details each workflow and the checks to require on `main`. Before pushing, the local equivalents are `composer check` and `composer test` (in `api`), `npm run lint`, `npm run format:check` and `npm test` (in `frontend`), and `scripts/smoke-test.sh`.

## Git workflow

### Branching: Gitflow

This project follows [Gitflow](https://www.atlassian.com/git/tutorials/comparing-workflows/gitflow-workflow):

- `main`: released, production-ready history only. Never commit to it directly.
- `develop`: the integration branch for the next release.
- `feature/<short-kebab-name>` (e.g. `feature/backend-skeleton`): new work. Branch it from `develop` and open its PR back into `develop`.
- `release/<version>`: branched from `develop` to stabilize a release. Merge it into `main` (tagged) and back into `develop`.
- `hotfix/<short-name>`: branched from `main` for urgent production fixes. Merge it into `main` (tagged) and back into `develop`.

Never commit on `main` or `develop` directly. Start a correctly-prefixed branch first. Each feature is one branch and one PR into `develop`.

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
