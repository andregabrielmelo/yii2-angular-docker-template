# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## What this is

A project template: an **Angular** frontend and a **Yii2 REST API** (PHP) on **PostgreSQL**, run locally and in production with **Docker Compose**. New projects start from it, so everything in it should be generic: no product features, no company-specific code.

[`PLAN.md`](PLAN.md) is the source of truth while the template is being built: where each part comes from (the Cartly frontend, yii2-app-advanced, forecho/yii2-rest-api, seonsfenix's `api/core`), the settled decisions (section 1), the target layout (section 2) and the build order (section 10). Read it before adding anything, and keep it up to date when a decision changes.

**Current state: phases 1 to 8 are done.** The development stack runs `db`, `mailpit`, the Yii2 API (`api` + `nginx`) and the Angular dev server (`frontend`, ported from Cartly): the `common/core` layer (problem-details errors, request IDs and JSON logs, base `ActiveRecord`/`ActiveController`/`SearchModel`, JWT and refresh tokens), auth (`/api/auth/*`) and users (`/api/users`, `/api/users/me`) with roles and permissions, all covered by Codeception tests, and described by `backend/openapi/openapi.json` (OpenAPI 3.1, browsable at `/api/docs` in development); the Angular app at <http://localhost:4200> covers sign-in and the account pages, the profile and the users admin. Production runs `deploy/compose.prod.yaml` (images: `backend/docker/Dockerfile` target `prod`, `frontend/Dockerfile` target `web`), checked end to end by `scripts/smoke-test.sh`. CI is in `.github/` (below). Next is phase 9: the docs, the feature guide and the rename script.

## Commands

```bash
docker compose up -d              # start the stack (reads .env; every variable has a default)
docker compose ps                 # db should report "healthy"
curl localhost:8080/api/health-check
docker compose logs -f api
docker compose exec api composer check        # validate + PHP-CS-Fixer + PHPStan (level 8) + Rector; must pass
docker compose exec api composer cs:fix       # fix code style
docker compose exec api composer test         # migrate the test database, then run the Unit and Functional suites; must pass
docker compose exec api composer openapi      # rewrite backend/openapi/openapi.json after changing an endpoint; commit it
docker compose exec api vendor/bin/codecept run Functional ActiveControllerCest   # one suite or test
docker compose exec api ./yii migrate         # also runs when the api container starts
docker compose exec api ./yii rbac/sync       # write the Role/Permission enums to the RBAC tables (also on start)
docker compose exec api ./yii seed/admin      # create the admin from ADMIN_EMAIL/ADMIN_PASSWORD when missing (also on start)
docker compose exec db psql -U app app        # a psql shell (app_test for the test database)
docker compose exec frontend npm test         # Vitest; also npm run lint, npm run format:check, npm run build
docker compose exec frontend npm run api:generate   # frontend/src/app/core/types/api-types.ts after `composer openapi`; commit it
docker compose down --volumes     # stop and delete the database; the init scripts run again on next start
scripts/smoke-test.sh             # build the production images, start deploy/compose.prod.yaml as app-smoke (port 18090), check it, remove it
```

## Layout

- `compose.yaml`: the development stack. Every port binds to `127.0.0.1`. Settings come from `.env` (`.env.example` lists them, with the same defaults as `compose.yaml`).
- `docker/postgres/initdb/`: runs once on an empty volume; creates `<DB_NAME>_test` and the `unaccent` extension. Migrations must also create any extension they rely on (`IF NOT EXISTS`), since production servers don't run these scripts.
- `frontend/`: the Angular app, ported from Cartly's (`core/`, `shared/`, `features/<feature>/`). [`frontend/README.md`](frontend/README.md) describes the layout, the session and the error handling. Node commands run in the `frontend` container (or on the host with Node 24); `node_modules` is a Compose volume.
- `deploy/`: production. `compose.prod.yaml` (`web`, `api`, the one-shot `migrate`, `db`), `env.template` (every setting; required ones have no value), and [`deploy/README.md`](deploy/README.md) (first deploy, TLS, updates, backups). The `web` image's nginx config is in `frontend/docker/nginx/`.
- `backend/`: the Yii2 API, layout after yii2-app-advanced: `api/` (web app), `common/` (shared config and the `core/` framework layer), `console/` (`./yii`, migrations), `docker/` (the PHP image, the dev nginx config). [`backend/README.md`](backend/README.md) describes each folder.
- PostgreSQL is pinned to major 18 (`postgres:18-alpine`); its data volume mounts `/var/lib/postgresql`, not `.../data`, as the 18+ images expect.

## Conventions

- Run PHP, Composer and `./yii` inside the `api` container (`docker compose exec api …`): the host's PHP is a different version.
- Backend settings come only from environment variables through `common\core\helpers\Env`; add a new one to `compose.yaml` (development), and to `deploy/compose.prod.yaml` (the `x-api-environment` block) and `deploy/env.template` (production). A setting production must have gets no default there (`${VAR:?message}`). No dotenv, no `*-local.php`.
- The production images contain only what runs: `backend/.dockerignore` keeps out `vendor/`, tests and runtime files, and the `prod` stage installs without dev packages (so swagger-php, Gii and the debug module aren't there: code that runs in production can't use them).
- Every PHP file starts with `declare(strict_types=1)`. Get components with their type, `Instance::ensure('db', Connection::class)`, not `Yii::$app->db` (PHPStan types `Yii::$app` as nullable).
- Migrations are namespaced: `console\migrations\M<yymmddhhmmss><Name>` (`./yii migrate/create 'console\migrations\CreatePostTable'`). A migration that needs a PostgreSQL extension creates it itself (`CREATE EXTENSION IF NOT EXISTS`).
- Routes are explicit rules in `api/config/routes.php`, all under `api/`; URL parsing is strict, so an unlisted URL is a 404.
- Controllers extend `common\core\rest\Controller` (or `ActiveController` for CRUD); models extend `common\core\db\ActiveRecord`, which picks its behaviors from the table's columns (`created_at`, `created_by`, `deleted_at`, `version`...). `backend/README.md` describes the conventions.
- Errors are exceptions, never hand-built error arrays: `ResponseHandler` turns them into problem details. Invalid input is a `ValidationException` (`$this->validate($model, $data)` in a controller). A message the client sees goes through `Yii::t('app/error', ...)` (or `app`), with its pt-BR translation in `common/core/messages/pt-BR/`.
- Features live in `common/domain/<feature>/` (models, services, enums both apps use) and `api/modules/<feature>/` (`controllers/`, `requests/` input models, `searches/`). Permissions are `<resource>:<action>` cases of `common\domain\users\Permission`, granted to roles in `Role::permissions()`; an `ActiveController` with `$resource = 'x'` checks `x:read`/`x:write`. Run `./yii rbac/sync` after changing them.
- Every endpoint is described with swagger-php attributes: the operation on the action (or on the class, for `ActiveController`'s actions), request and response shapes as `#[OA\Schema]` on the request model, the model, or a class in `api/modules/<feature>/resources/`; shared responses (`Components::NOT_FOUND`...) and parameters in `api/openapi/`. Then `composer openapi`. `OpenApiTest` fails on an undocumented action, `composer check` on a stale file.
- A feature's error codes are an enum implementing `common\core\exceptions\ProblemCode`, thrown as `new ApiException($status, $code)`. Every `Yii::t('app'|'app/error', ...)` needs its pt-BR entry (`MessagesTest` fails otherwise).
- Frontend: the access token lives only in `AuthService` (memory); never put a token in `localStorage`. Pages decide on the problem's `code` and status, show its `detail` (`problemMessage(error, 'fallback')`), and map a 422's fields with `fieldErrorsFrom`. Request and response types come from `ApiSchema<'Name'>` (generated), field names stay snake_case. `npm run lint` must pass (ESLint strictTypeChecked, Prettier, theme tokens only, the folder rules), and so must `npm test`.
- Links the API emails carry their token in the URL fragment (`#token=…`), never the query string, and point at the frontend's `/auth/...` pages (`APP_URL`).
- Never store a token in clear: refresh, confirmation and reset tokens are `OpaqueToken`s, saved as `OpaqueToken::hash()`. Anything that should end a user's sessions calls `User::endAllSessions()` (setting a password, disabling and deleting already do).
- Tests never touch the development database: `YII_ENV=test` selects `<DB_NAME>_test`, and each test runs in a transaction that is rolled back. Test-only models and endpoints go in `tests/Support/App`, their tables in `tests/Support/Migrations`. In functional tests, `$I->amSignedInAs(Role::Admin)`, `$I->amSignedInWith('x:read')` and `$I->haveUser()` create real users.

- Line endings are LF everywhere (`.gitattributes`, `.editorconfig`); PHP uses four-space indents, everything else two.
- Never commit `.env` or real credentials. Development defaults (`app`/`app`) are fine in `compose.yaml` and `.env.example`; production secrets only ever come from the environment.

## CI (`.github/workflows/`)

`backend.yml` (job `Backend`) runs the same commands as above in `compose.yaml`'s `api` and `db` containers: `composer check`, `composer audit --locked`, `composer test`. `frontend.yml` (`Frontend`): the API types check, `format:check`, `lint`, `npm test`, the build. `images.yml` (`Images`) runs `scripts/smoke-test.sh` and, on `main`, pushes the tested images to `ghcr.io/<owner>/<repo>/{api,web}:<sha>`. These three run on pushes to `main`/`develop` and PRs into them that touch their part (path filters), and by hand (`workflow_dispatch`). `pr-conventions.yml` checks the branch name and target and every commit message (rules below); `secret-scan.yml` runs gitleaks over the whole history; `codeql.yml` scans the TypeScript and the workflows. Every `uses:` is pinned to a commit SHA with a `# vX.Y.Z` comment; keep that form. Values from a PR reach a script through `env:`, never `${{ }}` inside `run:`. Dependabot opens weekly, grouped PRs into `develop` (Composer, npm, actions, base images, Compose images; never a major base image or PostgreSQL, nor PHP 8.6 yet), which is why the Dockerfiles write their versions in the `FROM` lines. [`.github/workflows/README.md`](.github/workflows/README.md) details each workflow and the checks to require on `main`. Before pushing, the local equivalents are `composer check` and `composer test` (in `api`), `npm run lint`, `npm run format:check` and `npm test` (in `frontend`), and `scripts/smoke-test.sh`.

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
