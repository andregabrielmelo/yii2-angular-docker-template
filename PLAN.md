# Plan: Angular + Yii2 REST API project template

A reusable starting point for new projects: an **Angular** single-page app and a **Yii2 REST API**, run locally and shipped with **Docker Compose**. A new project clones it, renames it, and starts adding features on day one with auth, users, permissions, error handling, tests and CI already in place.

## Where each part comes from

| Part | Source | What we take |
| --- | --- | --- |
| Frontend | `~/projects/cartly/frontend` | Almost all of it: Angular 22 standalone + signals, Signal Forms, Tailwind 4 + Spartan, the `core/` `shared/` `features/` layout and its lint checks, the auth service, interceptor and guards (reworked for bearer tokens), `readProblem`/`fieldErrorsFrom`, the TanStack `data-table` with URL state, OpenAPI-generated types, Vitest, ESLint (strictTypeChecked), Prettier. Not the shopping-list or invitation features. |
| Repo conventions | `~/projects/cartly` | Gitflow + Conventional Commits, `CLAUDE.md`/`AGENTS.md`, `.github/instructions`, CI split by side, pinned actions, Dependabot, gitleaks, ADRs in `docs/`. |
| Backend layout | [yii2-app-advanced](https://github.com/yiisoft/yii2-app-advanced) | Separate `common/`, `console/` and one web app (here `api/` instead of `frontend/` + `backend/`); the signup / verify email / password reset / resend verification forms and mails; PHPStan, Rector, Codeception 5, Docker files, Dependabot. |
| REST style | [forecho/yii2-rest-api](https://github.com/forecho/yii2-rest-api) | JWT bearer auth, `.env` config, JSON-only `request`/`response`, `requests/` input models validated in the controller, services holding the logic, `EventBootstrap` + request logging, an `ErrorCodes` catalog, a `/health-check` route. |
| Generic core | [seonsfenix `refactoring` › `api/core`](https://github.com/Seons-Sistemas/seonsfenix/tree/refactoring/api/core) | The base `rest\Controller` / `rest\ActiveController` / `IndexAction` / `Serializer`, `base\SearchModel` (`fields`/`expand` allow-lists), `db\ActiveRecord` (timestamps, soft delete, boolean typecast, audit log), `ResponseHandler`, `RequestId`, `LoggerBehavior`, `InvalidArgumentException`/`InternalException`, `ModelLoader`, `ArrayValidator`, `BaseType`, `CorsHelper`, the `i18n` message files, the custom Gii model generator, and per-feature modules (`controllers/ models/ searches/ services/`). |

Left out of the template (Seons-specific or heavy): the company/membership tenancy (`RequestContext`, `MembershipFilter`, plan entitlements in `Voter`), WebSockets, S3, QuickSight/WhatsApp, the PDF/CSV/XLSX export formatters. Section 9 lists which of these could come back as optional add-ons.

## 1. Decisions (settled 2026-12-14)

1. **Auth: JWT bearer** (as forecho does), with a refresh token the browser can't read. Details in section 4.
   - **Access token**: a JWT signed HS256 with `JWT_SECRET`, valid 15 minutes, claims `sub`, `iat`, `exp`, `jti`, `iss`/`aud` and `tv` (the user's token version). The Angular app keeps it **in memory only** (a signal in `AuthService`), never in `localStorage`, and sends it as `Authorization: Bearer …`.
   - **Refresh token**: an opaque random value in an HttpOnly, `Secure`, `SameSite=Strict` cookie scoped to `Path=/api/auth`, stored hashed in a `refresh_token` table. Every refresh rotates it; presenting an already-rotated token revokes its whole family (theft detection), with a short grace window so two tabs refreshing at once don't sign the user out.
   - **Revocation**: logout revokes the refresh family; changing the password or disabling a user bumps `user.token_version`, so every outstanding access token fails on its next request (the identity lookup compares `tv`) and all refresh tokens are revoked.
   - **Library**: `bizley/jwt` (Yii2 integration over `lcobucci/jwt` 5, with a `JwtHttpBearerAuth` filter); forecho's `sizeg/yii2-jwt` is no longer maintained. Confirm the version at scaffold time.
   - Scripts and other clients use the same login + refresh endpoints (the refresh token can also be sent in the body when a `client=cli` flag is set), so there's no second token kind to maintain.
2. **One origin, no CORS.** The browser only talks to the Angular origin: in development `ng serve` proxies `/api` to the API container; in production one nginx serves the built app and passes `/api` to PHP-FPM. This is also what lets the refresh cookie be `SameSite=Strict`. Yii serves its routes under the `api` prefix (seonsfenix's `UrlRule` `prefix => 'api'`), so nothing rewrites paths. `CorsHelper` + `CORS_ALLOWED_ORIGINS` stay for the day a second origin (a mobile app's web view, another site) needs it (empty by default).
3. **Errors are RFC 9457 problem details.** `ResponseHandler` (from seonsfenix) is rewritten to answer `application/problem+json` with `type`, `title`, `status`, `detail`, a `code` (the app's `ErrorCodes`), `requestId`, and on validation failures `errors: { field: [messages] }`, the shape Cartly's `problem.ts` and `fieldErrorsFrom` already read. Validation stays **422** (Yii's convention); `fieldErrorsFrom` switches from 400 to 422.
4. **Database: PostgreSQL** (the current major, pinned at scaffold time; as in Cartly). `yii\db\pgsql` driver, `yii\mutex\PgsqlMutex`, `timestamptz` columns, `jsonb` where a column holds documents, and the `unaccent` extension (created by the first migration) so `q` searches ignore case and accents with `ILIKE` + `unaccent()`, as Cartly's tables do. Migrations prefer the query builder so they stay portable, but may use Postgres features where they earn it.
5. **JSON field names stay snake_case** (the Yii attribute names). The generated TypeScript types follow them; no camelCase mapping layer on either side.
6. **PHP 8.5** (Yii 2.0.55, the latest release, predates PHP 8.6), `declare(strict_types=1)`, typed properties and native `enum`s replacing `BaseType`'s constant maps (seonsfenix has a TODO for exactly this).
7. **No API versioning at first** (`/api/users`, not `/api/v1/users`); the URL rules are set up so a `v2` prefix can be added per controller when it is needed.
8. **Single-tenant.** Tenancy (a company per request, as in seonsfenix) is an add-on for later (section 9); `ActiveController::applyFindModelScope()` and `SearchModel` keep the hook it would plug into.
9. **Messages in English and pt-BR**, picked from `Accept-Language`; English is the source language.

## 2. Repository layout

> Since 0.2.0 the backend is one application (`config/`, `controllers/`, `modules/`, `domain/`, `core/`, `commands/`, `migrations/`, `web/`), not the `api/`, `common/` and `console/` split below: see [ADR 013](docs/adr/013-one-yii-application.md). The paths in this plan are as it was built. Since then, models, enums and services live in `core/` ([ADR 018](docs/adr/018-models-enums-and-services-in-core.md)), and errors throw Yii's HTTP exceptions, with codes from the status ([ADR 019](docs/adr/019-yii-http-exceptions-and-status-codes.md)).

```
yii2-angular-docker-template/
├── backend/
│   ├── api/                      # the web application (yii2-app-advanced's "frontend" role)
│   │   ├── config/               # main.php, routes.php, test.php
│   │   ├── controllers/          # SiteController: health-check, error, OPTIONS
│   │   ├── modules/
│   │   │   ├── auth/             # login, logout, register, confirm, password reset, change password
│   │   │   └── users/            # /users/me, users admin (the example CRUD)
│   │   │       ├── Module.php
│   │   │       ├── controllers/
│   │   │       ├── requests/     # input models (forecho)
│   │   │       ├── searches/     # SearchModel subclasses (seonsfenix)
│   │   │       └── resources/    # response shapes where fields() is not enough
│   │   └── web/index.php
│   ├── common/
│   │   ├── config/               # main.php (db, cache, mailer, log, i18n, DI container), params.php, bootstrap.php
│   │   ├── core/                 # the generic framework layer, ported from seonsfenix api/core
│   │   │   ├── base/             # SearchModel
│   │   │   ├── behaviors/        # SoftDelete, BooleanTypecast, AuditLog
│   │   │   ├── components/       # RequestId
│   │   │   ├── db/               # ActiveRecord, ActiveQuery (soft-delete scopes), Migration (column helpers)
│   │   │   ├── exceptions/       # ErrorCode, HasErrorCode, ValidationException, StaleRecordException
│   │   │   ├── auth/             # JwtIssuer, RefreshTokenService (rotation, families, grace window)
│   │   │   ├── filters/          # PermissionFilter, (RateLimitFilter in phase 4)
│   │   │   ├── helpers/          # ModelLoader, CorsHelper
│   │   │   ├── log/              # JsonStreamTarget (JSON lines on stderr)
│   │   │   ├── messages/         # pt-BR (app.php, error.php); English is the source language
│   │   │   ├── rest/             # Controller, ActiveController, Serializer
│   │   │   ├── validators/       # ArrayValidator
│   │   │   └── web/              # ResponseHandler, RequestLogBehavior, CurrentUser
│   │   ├── domain/               # models and services both apps use, one folder per feature
│   │   │   └── users/            # User, RefreshToken, Permission enum, UserService, Mailer messages
│   │   └── mail/                 # layouts + confirm-email, reset-password (from yii2-app-advanced)
│   ├── console/
│   │   ├── config/
│   │   ├── controllers/          # SeedController (admin user), RbacController (sync roles/permissions), OpenapiController
│   │   └── migrations/           # namespaced: console\migrations\M<yymmddhhmmss><Name>
│   ├── tests/                    # Codeception: Unit, Functional (REST module against the test database); Support/App = test-only models and endpoints
│   ├── openapi/openapi.json      # generated, committed, checked in CI
│   ├── docker/                   # Dockerfile (php-fpm), nginx/dev.conf, php/*.ini, entrypoint-dev.sh
│   ├── composer.json, composer.lock, yii, codeception.yml
│   ├── phpstan.neon, rector.php, .php-cs-fixer.dist.php
│   └── README.md
├── frontend/                     # ported from cartly/frontend (section 5)
├── deploy/
│   ├── compose.prod.yaml         # nginx+app image, api image, postgres, (redis)
│   └── env.template
├── compose.yaml                  # development stack
├── docker/postgres/initdb/       # first-start scripts: the test database, extensions
├── .env.example
├── scripts/                      # rename-template.sh, export-openapi.sh
├── docs/                         # getting started, adding a feature, ADRs
├── .github/                      # workflows, instructions, dependabot, CONTRIBUTING
├── CLAUDE.md, AGENTS.md, README.md, USAGE.md, CHANGELOG.md, LICENSE
```

Namespaces: `api\…`, `common\…`, `console\…` (PSR-4 in `composer.json`, unlike seonsfenix's single `app\`). Code in `common` never imports from `api` or `console`; a PHPStan rule (or a small `scripts/check-layers.php`, the PHP twin of `check-structure.mjs`) enforces it.

## 3. Backend: what goes in `common/core`

Ported from seonsfenix, cleaned of tenancy and with types and tests added. **Built in phase 3**; where it differs from the list below, the "As built" notes at the end of this section win.

- **`rest\Controller`**: JSON content negotiation (drop XML/PDF/XLSX/CSV by default), `JwtHttpBearerAuth` as the `authenticator` (optional for `noAuthActions` and `options`), a `PermissionFilter` behavior, `verbs()`, and `validate(Model $model, array $params)` that throws `InvalidArgumentException` with `getErrors()`. The `user` component runs with `enableSession => false`; CSRF stays off, since nothing but the refresh endpoint reads a cookie.
- **`rest\ActiveController`**: the CRUD actions with `findModel()` (respecting `deleted_at`), `checkAccess()` mapping action → permission (`index/view → <resource>:read`, `create/update/delete → <resource>:write`, overridable through `permissionActions()`), and an `applyFindModelScope()` hook (empty by default; where tenancy or ownership plugs in). Pagination: `page` and `limit` (default 20, max 100).
- **`rest\IndexAction`** and **`rest\Serializer`**: list responses as `{ items, total, _meta: { totalCount, pageCount, currentPage, perPage } }` (no `_links`), sort with Yii's `sort=-name,created_at`, text search with `q`. These are the parameters the frontend's `injectTableQuery` writes to the URL.
- **`base\SearchModel`**: `fields` and `expand` validated against `fields()`/`extraFields()`, `deleted_at` filter, `q` handled by an overridable `applySearch()`. Drop the `company_id` coupling; keep the `asArray()` choice configurable.
- **`db\ActiveRecord`**: `TimestampBehavior`, `BlameableBehavior` (`created_by`/`updated_by`, the TODO in seonsfenix), `BooleanTypecastBehavior`, `SoftDeleteBehavior` + query scopes, `LogBehavior` writing to an `audit_logs` table (masking `password_hash`, tokens). Optimistic locking (`optimisticLock()` → `version` column) available per model, mirroring Cartly's ETag/If-Match idea in a Yii-native way.
- **Errors**: `ErrorCodes` (catalog with translated default messages), `InvalidArgumentException` (422 + field errors), `InternalException` (500, logs and hides details outside dev), `ResponseHandler` producing problem details for every non-2xx, including Yii's own `HttpException`s and uncaught errors.
- **Observability**: `RequestId` (honours an incoming `X-Request-ID`, returns it on every response), `LoggerBehavior` request log line (method, route, status, duration, user id), a JSON log target to stdout/stderr for Docker (instead of per-level files), `maskVars` for passwords, tokens and the `Authorization` header.
- **i18n**: `app` and `app/error` categories, `en-US` and `pt-BR`, language from `Accept-Language` via `ContentNegotiator`.
- **Helpers**: `ModelLoader` (nested arrays → models/relations), `ArrayValidator`, `CorsHelper`, `Security`.
- **DI**: services injected into controllers through constructor injection and the container definitions in `common/config/main.php` (seonsfenix), not forecho's `ServiceTrait`.

**As built (phase 3)**, the differences from the list above:

- Validation errors are a `ValidationException` (422 with an `errors` map), not `InvalidArgumentException`. There is no `InternalException`: any exception that is not a `UserException` is a 500 whose message is hidden (`debug` holds it when `YII_DEBUG`). Error codes are a string-backed `ErrorCode` enum (`validation_failed`, `stale_record`, ...); other errors get one from their status (`not_found`, `forbidden`).
- `ResponseHandler` and `RequestLogBehavior` are behaviors attached to the `response` component in `api/config/main.php`, so no `EventBootstrap` is needed. Problem details are written with a `problem` formatter (`application/problem+json`).
- A stale `version` (optimistic locking) becomes a `StaleRecordException` (409, `stale_record`) in `rest\Controller::runAction()`.
- Soft-delete scopes live on a typed `db\ActiveQuery` (`notDeleted()`, `onlyDeleted()`) instead of a query behavior. `find()` itself does not filter; `ActiveController` and `SearchModel` do.
- `ActiveRecord` attaches its behaviors from its columns: `created_at`/`updated_at` (timestamps), `created_by`/`updated_by` (blame), `deleted_at` (soft delete), `version` (optimistic lock); audit logging is on unless a model sets `$audited = false`. A new record starts with its columns' defaults. Timestamps serialize as ISO 8601.
- The audit table is `audit_log` (singular, like every table), with `jsonb` old/new values of the changed attributes only; attributes that look like secrets are redacted.
- No custom `IndexAction` (Yii's, with `prepareDataProvider`) and no `Security` helper (Yii's `Security` is enough). `DateHelper` was not needed.
- Gii uses its stock model generator, configured with the core base classes (`api/config/main.php`), not a custom generator.
- The language is negotiated from `Accept-Language` as the app starts (so a 404 is translated) and again in `rest\Controller`; `params['languages']` lists them. English strings are the message keys; `messages/pt-BR` holds the translations.
- Test-only resources (`test_item`, `test_tag`, two fixed bearer tokens) live in `tests/Support`, with their own migration namespace applied only to the test database.

## 4. Backend: auth, users and permissions

Endpoints (all under `/api`):

| Method | Path | Notes |
| --- | --- | --- |
| GET | `/health-check` | DB ping; used by Compose healthchecks |
| POST | `/auth/register` | Creates an inactive user, emails a confirmation link |
| POST | `/auth/confirm-email` | Token from the email |
| POST | `/auth/resend-confirmation` | Always 204 (no account enumeration) |
| POST | `/auth/login` | Returns `{ access_token, expires_in }` and sets the refresh cookie; rate limited |
| POST | `/auth/refresh` | Rotates the refresh cookie, returns a new access token; 401 when there's no valid session |
| POST | `/auth/logout` | Revokes the refresh family, clears the cookie |
| POST | `/auth/forgot-password`, `/auth/reset-password` | From yii2-app-advanced's forms; a reset revokes every token of the user |
| POST | `/auth/change-password` | Bumps `token_version`, revokes the other refresh families, returns a fresh token pair for this client |
| GET/PATCH | `/users/me` | Profile + `permissions[]`, what `CurrentUserService` loads |
| GET, POST · GET, PATCH, DELETE | `/users` · `/users/{id}` | Admin CRUD, the worked example of `ActiveController` + `SearchModel` |

- **Users**: `user` table from yii2-app-advanced (`status`, `auth_key`, `password_hash`, `verification_token`, `password_reset_token`) plus `name`, `token_version`, `deleted_at`, timestamps.
- **Refresh tokens**: `refresh_token` table (`user_id`, `family_id`, `token_hash` (SHA-256), `expires_at` (14 days, sliding up to a 30-day absolute limit), `revoked_at`, `replaced_by_id`, `user_agent`, `ip`, `created_at`). `RefreshTokenService` issues, rotates (keeping the previous token valid for ~30 seconds for concurrent tabs) and revokes; a console command prunes expired rows. The cookie's `Secure` flag comes from `.env` so plain-HTTP `localhost` works in development.
- **Identity lookup**: `User::findIdentityByAccessToken()` validates the JWT (signature, `exp`, `iss`, `aud`), loads the active user and compares `tv` with `token_version`, so revocation takes effect on the next request without a token blacklist.
- **Refresh and CSRF**: the refresh cookie is `SameSite=Strict` and only sent to `/api/auth`; `refresh` and `logout` also require a JSON `Content-Type`, which a cross-site form can't send without a CORS preflight the API refuses.
- **Permissions**: Yii RBAC (`yii\rbac\DbManager`) with permissions named `resource:action` (`users:read`, `users:write`), roles `admin` and `user`, defined in one PHP enum/class and synced by `yii rbac/sync`. `/users/me` returns the flattened permission list; the frontend's `Permission` enum and `permissionGuard` mirror it, as in Cartly.
- **Rate limiting**: a cache-backed limiter on login, register and password reset (per IP + email), returning 429 problem details.
- **Mail**: `yii2-symfonymailer`; Mailpit in development so confirmation and reset emails are visible at `localhost:8025`.
- **Seeding**: `yii seed/admin` creates the first admin from `.env`.

**As built (phase 4)**, the differences from the list above:

- `register`, `resend-confirmation` and `forgot-password` answer **202** (an email may be on its way); `confirm-email`, `reset-password` and `logout` answer 204. Registering an address that is taken is a 422 on `email`; sign-in still never says whether an address exists (unknown address and wrong password are the same 401, and take the same time).
- Error codes of this feature: `invalid_credentials` (401), `email_not_confirmed` and `account_disabled` (403, only after a correct password), `invalid_link` (400), `session_expired` (401 from refresh), `own_account` (403), plus the core's `too_many_requests` (429) and `unsupported_media_type` (415). Feature codes are their own enum implementing `common\core\exceptions\ProblemCode`, thrown with `ApiException`.
- The `user` table has no `auth_key` (no sessions or cookie logins). `status` is a string (`inactive`, `active`, `disabled`). Confirmation and reset tokens are stored as SHA-256 hashes with their own expiry columns (3 days, 1 hour), and are single-use. An email address is unique among users that aren't deleted.
- Setting a password, disabling or deleting a user bumps `token_version` and revokes their refresh tokens, in `User` itself, so every path (reset, change, admin edit) gets it. A password reset also activates an unconfirmed user (the link proves the address).
- Refresh grace window: a token presented again within 30 seconds of its rotation returns a new access token but **no new refresh token** (the concurrent request already set the cookie). After 30 seconds it revokes the family.
- `change-password` revokes every family, then starts a new one for the calling client.
- One role per user (`admin` or `user`); `Role` and `Permission` enums in `common/domain/users`, written to the tables by `./yii rbac/sync`. The RBAC tables come from a namespaced migration with Yii's PostgreSQL schema. `/users/me` and `?expand=role,permissions` give the role and the flattened permissions.
- `PATCH /users/me` changes the name only; changing the email address (it needs a confirmation) is left for a project that needs it. Admins can't disable, demote or delete themselves.
- The refresh token classes (`JwtIssuer`, `RefreshTokenService`, `RefreshCookie`, the `RefreshToken` model) are in `common/core/auth`, generic and keyed by user id; the user model and flows are in `common/domain/users`.
- Rate limits (`common\core\filters\RateLimitFilter`, cache-backed): login 10 per 15 minutes per IP and email; register 10 per hour per IP; resend and forgot 5 per hour per IP and email; email links 20 per 15 minutes per IP.
- In development the `api` container also runs `./yii rbac/sync` and `./yii seed/admin` on start (admin `admin@example.com` / `admin12345` unless `.env` says otherwise). `./yii token/prune` deletes dead refresh tokens (production runs it daily).

## 5. Frontend: port from Cartly

Copy `cartly/frontend` and remove what is Cartly-specific:

- **Remove**: `features/shopping-lists`, `features/invitations`, `core/constants/measurement-units*`, `core/enums/measurement-unit*`, Cartly branding (`favicon.svg`, the `cartly.theme` key → `app.theme`, titles).
- **Keep as is**: build/lint/test config (`angular.json`, `tsconfig*`, `eslint.config.js`, `.prettierrc`, `vitest-base.config.ts`, `components.json`, `.postcssrc.json`), `scripts/check-structure.mjs` and `check-tokens.mjs`, `shared/ui` (Spartan), `shared/components` (layouts, header, theme toggle, data table, field errors, reveal toggle), `shared/testing`, `ThemeService` + `public/theme-init.js`, the security headers on the dev server.
- **Adapt**:
  - `proxy.conf.mjs`: target `API_URL` (default `http://api:8080` inside Compose, `http://localhost:8080` outside), no `pathRewrite` (Yii serves `/api`), HTTP in development.
  - **Auth layer (the biggest change)**:
    - `AuthService` keeps the access token in a signal (memory only) with its expiry. `login()` stores the returned token; `refresh()` calls `/api/auth/refresh` and is shared, so any number of callers make one request; `logout()` posts, then forgets the token and the user whatever the answer.
    - `app.config.ts`: drop `withXsrfConfiguration`; `provideAppInitializer` calls `refresh()` once, which restores the session after a reload (401 just means signed out).
    - `authInterceptor`: adds `Authorization: Bearer …` to `api/` requests except `api/auth/*`; on a 401 it refreshes once and retries the request; if the refresh fails it clears the session and sends the user to `/auth/login?returnUrl=…` (Cartly's behaviour). It also refreshes ahead of time when the token is within a minute of expiring.
    - Tabs: refreshes are serialized across tabs with the Web Locks API (`navigator.locks`), and a `BroadcastChannel` tells the other tabs about sign-in and sign-out.
    - `CurrentUserService`, `authGuard` and `permissionGuard` keep their shape (`/users/me` decides who is signed in).
  - `core/types/problem.ts`: read the Yii problem details (`detail`, `errors`, `code`, `requestId`); `fieldErrorsFrom` on 422.
  - `shared/components/data-table/table-query.ts`: map table state to `page`, `limit`, `sort` (`-name`), `q`; read `total` from the `Serializer` envelope.
  - `features/auth` pages (login, register, confirm email, forgot/reset password, resend confirmation), `features/profile`, `features/users`, `features/home`: point at the new endpoints; field names follow snake_case.
  - `npm run api:generate`: `openapi-typescript ../backend/openapi/openapi.json`.
- **Docker**: a `frontend/Dockerfile` with a dev target (`ng serve --host 0.0.0.0`) and a production target that builds and copies `dist/` into the nginx image (section 6).

## 6. Docker

**Development (`compose.yaml`)**

| Service | Image / build | Notes |
| --- | --- | --- |
| `api` | `backend/docker/Dockerfile` target `dev` (`php:8.5-fpm-alpine`) | Source mounted, runs as the host user's ids, Xdebug off by default (`XDEBUG_MODE`), composer cache volume, waits on `db` healthy; on start installs `vendor/` if missing and runs `yii migrate --interactive=0` |
| `nginx` | `nginx:1.30-alpine` + `backend/docker/nginx/dev.conf` | Port 8080; static files from `api/web`, everything else to `api:9000` (FastCGI) |
| `frontend` | `frontend/Dockerfile` target `dev` | Source mounted, `node_modules` in a volume, port 4200, proxies `/api` to `api` |
| `db` | `postgres` (current major) | Named volume, `pg_isready` healthcheck, an init script that creates the `*_test` database for Codeception and the `unaccent` extension in both |
| `mailpit` | `axllent/mailpit` | SMTP 1025, UI 8025 |
| `redis` *(profile `redis`)* | `redis:7` | Optional cache/session/queue backend |

`docker compose up` is the one command to run everything; `docker compose exec api ./yii …` and `docker compose exec api vendor/bin/codecept run` for backend tasks. A `Makefile` (or `just`) wraps the common ones.

**Production (`deploy/compose.prod.yaml`)**

- `web`: nginx serving the built Angular app, SPA fallback to `index.html`, `/api` → `api:9000` (FastCGI), security headers and CSP (the ones Cartly's dev server sets), gzip/brotli, long cache for hashed assets.
- `api`: multi-stage image (`composer install --no-dev --classmap-authoritative`, opcache with `validate_timestamps=0`, non-root user), migrations as a one-shot `migrate` service that `api` depends on.
- `db`, optional `redis`; TLS left to a reverse proxy in front (Cartly's certbot hook can be reused).
- Config only from environment variables (`deploy/env.template`); `JWT_SECRET` (at least 256 bits) and DB passwords required (Yii's cookie validation is off, so there's no `COOKIE_VALIDATION_KEY`), startup fails without them.

## 7. Quality and CI

- **Backend**: PHP-CS-Fixer (PER-CS 2.0 + `declare_strict_types`; seonsfenix already uses PHP-CS-Fixer), PHPStan at a high level with a Yii2 extension and a baseline, Rector (as yii2-app-advanced does), `composer validate --strict`, `composer audit`.
- **Tests (Codeception 5)**: `Unit` for core classes (`SearchModel`, `ResponseHandler`, behaviors, `ModelLoader`) and services; `Functional` suite (the REST module, in-process) hitting the REST module against the test database with fixtures (login, refresh rotation and reuse detection, revocation after a password change, expired and tampered JWTs, permissions, pagination/sort/search, problem-details shapes). Seonsfenix's `tests/api/*Cest.php` show the style.
- **Frontend**: Cartly's Vitest specs that survive the port, plus `lint`, `format:check`, `lint:tokens`, `lint:structure`, and a check that `api-types.ts` matches `openapi.json`.
- **OpenAPI**: `zircote/swagger-php` attributes on controllers, request models and resources (seonsfenix already has it in `require-dev`); `yii openapi/export` writes `backend/openapi/openapi.json`; CI fails if it is stale. Development serves Scalar or Swagger UI at `/api/docs`.
- **GitHub Actions** (from Cartly, actions pinned to SHAs): `backend.yml` (composer cache, CS, PHPStan, Rector dry-run, Codeception with a PostgreSQL service, OpenAPI drift), `frontend.yml` (as in Cartly), `docker.yml` (build both images; push to GHCR on `main`), `pr-conventions.yml` (Gitflow branch + Conventional Commits), `secret-scan.yml` (gitleaks), `codeql.yml` (JS/TS + actions). Dependabot for composer, npm, actions and Docker base images, into `develop`.

## 8. Docs and template ergonomics

- `README.md` (what it is, quick start), `USAGE.md` (commands), `docs/` with getting started, *Adding a feature, step by step* (migration → Gii model → domain service → request + search models → controller + URL rule → OpenAPI → `npm run api:generate` → feature service, page, table, dialog → tests), and ADRs for the decisions in section 1.
- `CLAUDE.md` / `AGENTS.md` and `.github/instructions/{backend,frontend}.instructions.md`, written for this stack in the style of Cartly's.
- `scripts/rename-template.sh <ProjectName>`: rewrites the app name, Compose project name, image names, `localStorage` key, page titles and `composer.json`/`package.json` names, then deletes itself.
- Gii is enabled in development at `/api/gii` with the custom model generator, so a new table becomes a model with the right base class in one step.

## 9. Optional add-ons (not in the first version)

Each would live behind a Compose profile or a documented recipe, so the base template stays small:

- Multi-tenancy (seonsfenix's `RequestContext` + a `Tenant-Id` header filter + `applyFindModelScope`).
- Background jobs (`yii2-queue` on DB or Redis, a `worker` service).
- Tabular exports (seonsfenix's `TabularDocument` + PDF/CSV/XLSX formatters via `Accept`).
- Object storage (`IObjectStorageService` with S3/MinIO).
- Positionable records (`PositionBehavior`), cloning (`ClonableBehavior`).

## 10. Build order

Each phase ends with something that runs, and is its own PR into `develop`:

1. **Repo skeleton** ✅: git init with `main`/`develop`, licence, `.gitignore`/`.gitattributes`/`.editorconfig` (LF), `CLAUDE.md` stub, Compose with `db` + `mailpit`.
2. **Backend skeleton** ✅: Composer project (`yiisoft/yii2`, symfonymailer, dev tools), `api`/`common`/`console` configs read from environment variables (`common\core\helpers\Env`; no dotenv, Compose passes them), `api` Docker image + dev `nginx`, `/api/health-check`, namespaced migrations, CS/PHPStan (level 8)/Rector passing.
3. **Core layer** ✅: port and test `common/core` (section 3); `ResponseHandler` problem details; request ID and logging; Codeception `Unit` and `Functional` suites (`composer test`).
4. **Auth and users** ✅: migrations, RBAC sync, seed, the endpoints in section 4, `Functional` tests for all of them.
5. **OpenAPI** ✅: attributes, export command, docs UI, committed `openapi.json`. As built: swagger-php 7 attributes (a dev dependency) on the controllers (operations), the models and request models (schemas), and in `api/openapi/` (the root, `ProblemDetails`, `PageMeta`, shared responses and parameters); response shapes that are not a model live in `api/modules/<feature>/resources/`. OpenAPI 3.1. `composer openapi` exports, `composer check` fails when the file is stale, `OpenApiTest` fails when an action is undocumented or an operation reaches no action. Development serves Scalar (pinned, with SRI) at `/api/docs`, from the description built live.
6. **Frontend port** ✅: copy, strip, adapt (section 5); generated types; specs green; runs in Compose against the API. As built: Cartly's frontend without the lists and invitations; the brand is `APP_NAME` (`core/constants/app-name.ts`), the lucide box icon and `app.theme`. `AuthService` holds the access token in memory, refreshes once at startup and shares refreshes (Web Locks across tabs, a `BroadcastChannel` for sign-in and sign-out); `authInterceptor` sends the bearer token, refreshes in the token's last minute and once on a 401. Pages read the problem's `code` (`email_not_confirmed`, `invalid_link`) and a 422's snake_case `errors`. The emails link to `/auth/confirm-email#token=…` and `/auth/reset-password#token=…` (the fragment, as in Cartly). The profile saves with its `version` and reloads on a 409; the users admin lists (id, name, email, status; sorted, searched and paged by the API) and deletes, never your own account. Creating and editing users from the UI is left for later. Compose's `frontend` service: `frontend/Dockerfile` target `dev` (Node 24), `node_modules` in a volume, `npm ci` on start when `package-lock.json` changed, `API_URL=http://nginx:8080`, port `FRONTEND_HOST_PORT` (4200), which `APP_URL` follows.
7. **Production images and deploy Compose** ✅: nginx `web` image, `api` image, migrate job, `env.template`; a smoke test that starts the prod stack in CI and logs in. As built: `backend/docker/Dockerfile` gains `vendor` (`composer install --no-dev`, classmap-authoritative) and `prod` (php.ini-production, opcache with `validate_timestamps=0`, FPM as `www-data`, root-owned code, `app-migrate`); `frontend/Dockerfile` gains `build` (`ng build`, every text file also gzipped) and `web` (nginx 1.30: `gzip_static`, SPA fallback, 404 for missing files, a year's immutable cache for hashed names, `no-cache` for the rest, the dev server's CSP without `ws:` plus the other security headers, `/api` to `API_UPSTREAM` over FastCGI, `TRUSTED_PROXIES` → `set_real_ip_from`). No brotli: the official nginx image has no module for it, and gzip is enough behind a proxy that can add it. `deploy/compose.prod.yaml`: `db`, `migrate` (migrations, `rbac/sync`, the first admin from `ADMIN_EMAIL`), `api` after it, `web` on `127.0.0.1:8080`; required variables fail with `${VAR:?}`, and the API refuses the development JWT secret in production. `deploy/README.md` covers the first deploy, TLS (Caddy), updates and rollback, logs, pruning and backups. `scripts/smoke-test.sh` builds and starts the stack as `app-smoke` with throwaway secrets and checks the app, a deep link, headers, caching, sign-in with the cookie's attributes and `/api/users/me`; CI runs it in phase 8. Redis stays out until something needs it.
8. **CI and repo automation** ✅: workflows, Dependabot, rulesets documented. As built, in `.github/` after Cartly's (actions pinned to SHAs, `contents: read` by default, `persist-credentials: false`, timeouts, path filters, cancelled superseded PR runs): `backend.yml` (`Backend`) runs in `compose.yaml`'s own `api` image and PostgreSQL rather than a `services:` database, so CI and development can't drift: `composer install` (cache via `COMPOSER_CACHE`, a folder `actions/cache` keeps), `composer check` (validate, CS, PHPStan, Rector, OpenAPI drift), `composer audit --locked`, `composer test`; `frontend.yml` (`Frontend`) as Cartly's; `images.yml` (`Images`) instead of a separate `docker.yml`: runs `scripts/smoke-test.sh` on every relevant PR and, on `main`, pushes the images it tested to `ghcr.io/<owner>/<repo>/{api,web}:<sha>`; `pr-conventions.yml` and `secret-scan.yml` (gitleaks CLI by checksum) unchanged; `codeql.yml` for `javascript-typescript` and `actions` (CodeQL has no PHP). Dependabot covers Composer, npm, actions, the Dockerfiles' base images (versions moved from `ARG`s into the `FROM` lines so it can read them; no majors, no PHP 8.6 yet) and both Compose files (no PostgreSQL majors), grouped, into `develop`. `.github/workflows/README.md` documents each workflow and the ruleset (required: `Backend`, `Frontend`, `Images`, `Gitflow branch`, `Conventional Commits`, `Secret scan`). Found on the way: a fresh clone failed PHPStan until `codecept build` had generated the tester classes, so `composer phpstan` now runs it first.
9. **Docs and rename script** ✅: README, USAGE, the feature guide (worked with a small example resource), ADRs, `rename-template.sh`; tag `v0.1.0`. As built: `docs/getting-started.md`, `docs/adding-a-feature.md` (a `projects` resource through every layer; its code was built and checked in a throwaway branch, then pasted in verbatim, not kept in the template), `docs/adr/001`–`012` (section 1's decisions plus configuration, the committed contract and Compose), `USAGE.md`, `AGENTS.md` (the rules, moved out of `CLAUDE.md`) and `.github/instructions/{backend,frontend}.instructions.md`. `scripts/rename-template.sh "Name" [slug]` rewrites the names, keys and package names with `perl` (literal, portable), refreshes `composer.lock`'s hash in the api container, and deletes itself; checked on a copy with `composer validate`, the frontend suite and the smoke test. Gii's model generator also runs from the console (`./yii gii/model`, config shared in `common/config/gii.php`); its web form is at `/gii`, not `/api/gii`. `migrate/create` writes strict, final migrations on the core base, with the core columns for `Create<Name>Table`. Building the example found and fixed: new records' integer defaults were strings (`"version": "0"` on create), and the `frontend` container couldn't read `backend/openapi/` for `npm run api:generate`. The `v0.1.0` tag waits for the first release (`release/0.1.0` into `main`).

## Open questions

- Does the template live on GitHub as a *template repository* (like `dotnet-angular-aspire-template-simple`), and under which account?
- Access token lifetime (15 min) and refresh lifetime (14 days sliding, 30 days absolute): fine as defaults?
