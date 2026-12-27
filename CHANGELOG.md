# Changelog

Releases follow [Semantic Versioning](https://semver.org/); each is a `release/<version>` (or, for a fix, `hotfix/<version>`) branch merged into `main` and tagged `v<version>`.

## Unreleased

- **Breaking: the migrations are squashed** into their final form: `refresh_token` and `user.token_version` are never created, the drop migration is gone, and the test tables are one migration (`tests/Support/Migrations/M261214000000CreateTestTables`). A database migrated before this needs `./yii migrate/fresh` (and `tests/bin/yii migrate/fresh` for the test database), or the rows of the two deleted refresh-token migrations removed from its `migration` table.
- **Breaking: the ADRs are rewritten as the current decisions**, one per topic, numbered 001 to 016 ([`docs/adr/`](docs/adr/README.md)). Earlier records are in git history.
- **Security: `PATCH /api/users/me` validates its body** with the `profile` scenario, so users can change only their own name, not their roles, status or email.
- **Security: error and warning logs record only `$_GET`** again, not request bodies, files or cookies ([ADR 013](docs/adr/013-log-files-on-a-volume.md)).
- **The tests run on the test database again.** `config/test.php` (with `config/test_db.php`, which reads `DB_TEST_DSN`) is the suites' app, and `tests/bin/yii` migrates the test database; `composer test` no longer touches the development one.
- **Errors are RFC 9457 problem details again** ([ADR 010](docs/adr/010-problem-details-errors.md)): `core/web/ErrorHandler` answers `application/problem+json` (or `+xml`) with `type`, `title`, `status`, `detail`, `code` and `requestId`, and `errors` for a 422. A stale `version` is a 409 `stale_record` (`StaleRecordException`), an unsupported method a 405 with a body. `ProblemCode` is gone: `HasErrorCode` returns an `ErrorCode`. Lists are `{items, total, _meta}` again.
- **`GET /api/health-check`** answers `{"status":"ok","checks":{"db":"ok"}}`, or a 503 when the database doesn't answer.
- The API refuses to start in production with the development `JWT_SECRET`.
- **Security: passwords and tokens never reach a trace.** Their parameters are `#[\SensitiveParameter]`, so the error log can't record them even where PHP keeps arguments (the development image).
- **The production image runs again:** it creates `runtime/logs`, so the `logs` volume starts owned by `www-data` (the `migrate` job failed with "Permission denied"), and `scripts/smoke-test.sh` reads the admin's `roles` list.
- **Breaking: no clone endpoint and no `deleted` filter.** `ActiveController::$cloneable`, `CloneAction`, `SearchModel::$deletedFilter` and `ActiveQuery::filterDeleted()` are gone; `CloneableBehavior::cloneActiveRecord()` stays, for a service to call. `SoftDeleteHooks` is gone: listen to `SoftDeleteBehavior`'s events. A model with `PositionBehavior` returns `OP_ALL` from `transactions()`.
- `ActiveRecordHelper` and `SiteController::actionError()` are gone.
- **Breaking: one JWT, no refresh tokens** ([ADR 011](docs/adr/011-one-jwt-in-local-storage.md)). Signing in returns one access token, valid 24 hours (`ACCESS_TOKEN_TTL`), which `POST /api/auth/refresh` trades for a new one while it's valid. The refresh cookie, `logout`, the `"client": "cli"` mode, `./yii token/prune` and the `REFRESH_TOKEN_TTL`, `REFRESH_TOKEN_MAX_TTL` and `AUTH_COOKIE_SECURE` settings are gone. `change-password` answers 204. Tokens can't be revoked: a password change no longer signs other devices out. The Angular app keeps the token in `localStorage`. `UserService::accessToken()` issues it; `RefreshTokenService`, `RefreshToken`, `Rotation`, `IssuedRefreshToken`, `AccessToken`, `RefreshCookie` and `User::issueAccessToken()` are gone. `TODO.md` keeps the design for bringing sessions back.
- **Breaking: Yii's RBAC and AccessControl directly** ([ADR 012](docs/adr/012-rbac-roles-in-code.md)). `User`'s `roles` and `permissions` read and assign RBAC roles through the `authManager`; `ActiveController` checks `<resource>:read|write` with `AccessControl`, and `checkAccess()` is for rules about one record. `AuthorizationServiceInterface`, `RbacAuthorizationService` and `PermissionFilter` are gone.
- Emails are sent from `MAILER_FROM`, named `APP_NAME`; the `ADMIN_EMAIL`, `SENDER_EMAIL` and `SENDER_NAME` settings are gone. The v1 module lists its controllers (`v1/auth`, `v1/me`, `v1/users`).
- **Access tokens: a `Jwt` component and `JwtHttpBearerAuth` over `lcobucci/jwt`** ([ADR 011](docs/adr/011-one-jwt-in-local-storage.md)). `bizley/jwt` is gone; `JwtIssuer` and `AccessTokenClaims` are replaced by `Jwt` (`issue()`, `loadToken()`) and `JwtHttpBearerAuth`, which passes the verified token to `User::findIdentityByAccessToken()`. `User::issueAccessToken()` issues a user's token. Tokens, claims and settings are unchanged.
- **Breaking: no OpenAPI description for now** ([ADR 009](docs/adr/009-snake-case-json-and-hand-written-types.md)). The swagger-php attributes and swagger-php itself, `core/openapi/`, `./yii openapi/export|check` (`composer openapi`, and its step in `composer check`), `openapi/openapi.json`, `OpenApiTest`, and the reference at `/api/docs` (`DocsController`, its routes and CSP, the Dockerfile's `openapi` stage, its smoke checks) are gone, as are the classes that only carried a schema (`CreateUserRequest`, `UpdateUserRequest`, `UpdateProfileRequest`, `CurrentUser`, `UserPage`, `AccessTokenResponse`). The frontend's API types are written by hand (`core/types/user.ts`, and each feature's `types/`); `api-types.ts`, `ApiSchema`, `npm run api:generate` and openapi-typescript are gone. A generator that reads the PHP types and docblocks is an open item in [`TODO.md`](TODO.md).
- **`refresh` and `logout` accept any body type.** `RequireJsonFilter` and the `UnsupportedMediaType` (415) OpenAPI response are gone; the cookie's CSRF protection is `SameSite=Strict`. Bringing the check back is an open item in [`TODO.md`](TODO.md).
- **Breaking: the API reference is public in production** ([ADR 009](docs/adr/009-snake-case-json-and-hand-written-types.md)). `/api/docs` (Scalar) and `/api/docs/openapi.json` are routes in every environment and serve `openapi/openapi.json`, which the api image now builds from its own code (Dockerfile stage `openapi`). `DocsController` no longer builds the description, so in development the page shows the last `composer openapi`. The web image gives `/api/docs` its own CSP, which allows Scalar from jsDelivr.
- **Breaking: `domain/` is gone** ([ADR 002](docs/adr/002-one-yii-application.md)). Models are in `core/models/` (`app\core\models\User`), enums in `core/enums/` (`Role`, `Permission`, `UserStatus`), services in `core/services/` (`UserService`). Gii writes models to `app\core\models`.
- **Breaking: errors throw Yii's HTTP exceptions** ([ADR 010](docs/adr/010-problem-details-errors.md)). `ApiException` and `AuthError` are gone, and an error's `code` is its status in snake case unless a client must tell it apart: `invalid_credentials` and `session_expired` are now `unauthorized`, `account_disabled` and `own_account` `forbidden`, `invalid_link` `bad_request`. `email_not_confirmed` (`EmailNotConfirmedException`) stays. The reset-password page treats a 400 as a bad link.
- **Breaking: every environment variable is required** ([ADR 006](docs/adr/006-configuration-from-required-environment-variables.md)). `env()` throws when one isn't set, and the code has no defaults. `DB_DSN` and `DB_TEST_DSN` replace `DB_HOST`, `DB_PORT`, `DB_NAME` and `DB_TEST_NAME`; `ACCESS_TOKEN_TTL`, `REFRESH_TOKEN_TTL`, `REFRESH_TOKEN_MAX_TTL` and `CORS_ALLOWED_ORIGINS` are now in both Compose files and `deploy/env.template`. `config/constants.php`, `config/bootstrap.php` and `config/gii.php` are gone (Gii is in `common.php`), and `DEV_ALLOWED_IPS` too: the debug panel and Gii accept any address in development.
- **Breaking: logs go to files only** ([ADR 013](docs/adr/013-log-files-on-a-volume.md)). `JsonStreamTarget` and `runtime/logs/openapi.log` are gone; production keeps `runtime/logs/` on a `logs` volume. `ResponseHandler` and `RequestLog` (was `RequestLogBehavior`) run from the response's `beforeSend`/`afterSend` events, without custom formatters.
- **The API reference in production** ([ADR 009](docs/adr/009-snake-case-json-and-hand-written-types.md)): `/api/docs` serves the committed `openapi.json` outside development, with a CSP of its own in the web image. The web image's `/api/` location is now `^~`, so no file location takes an API path.
- **`AuthorizationServiceInterface`** (`core/auth/`, bound to `RbacAuthorizationService`, which takes the `authManager` as `yii\rbac\ManagerInterface` in its constructor) replaces the static `Rbac` helper: `assignRole()`, `roleOf()`, `permissionsOf()`, `hasPermission()`. The sync is now only in `RbacController` (`./yii rbac/sync`, unchanged).

## 0.2.0 (2026-12-24)

- **Breaking: the backend is one Yii application** ([ADR 002](docs/adr/002-one-yii-application.md)). `api/`, `common/` and `console/` are gone. In their place are `config/` (`common.php`, `web.php`, `console.php`), `controllers/`, `modules/`, `domain/`, `core/` (now with `openapi/`), `commands/`, `migrations/` (templates in `migrations/templates/`), `mail/`, `web/` and one `runtime/`. Every class moved to the `app\` namespace. To keep an existing database, rename its migration history once:

  ```sql
  UPDATE migration SET version = replace(version, 'console\migrations\', 'app\migrations\') WHERE version LIKE 'console%';
  ```

- **`CloneableBehavior`**: copies a record and the records it owns (nested, in order) in one transaction; an invalid copy is a 422 and saves nothing. `ActiveController::$cloneable` adds `POST /<resource>/{id}/clone`.
- **`PositionBehavior`**: a 1..n order per group, kept on insert, move, group change, delete, soft delete and restore, with an advisory lock per group; `Migration::positionColumn()` and `addPositionConstraint()` (unique, deferred to commit).
- **Soft-deleted rows on request:** `ActiveQuery::filterDeleted()`, and `deleted=only|with` on a search model that sets `$deletedFilter`.
- Soft delete and restore run in a transaction, events included; a record with a `TransactionalBehavior` runs every save and delete in one.
- PHP-CS-Fixer imports the fully qualified class names Rector writes.
- Dependency updates (Angular, Yii's debug, Gii and Symfony Mailer 5, Rector, PHPStan, nginx 1.31, actions). TypeScript stays on 6.0, the version Angular 22 supports; Dependabot no longer proposes TypeScript minor or major updates.

## 0.1.1 (2026-12-24)

Fixes for what failed on the first CI run on GitHub.

- **Security:** Yii 2.0.56 and Symfony 7.4.27 / 8.2.2, for advisories published in December 2026 (among them XSS in `Html::renderTagAttributes()` and `Formatter::asUrl()`, and a route alias that bypassed `AccessControl` and `VerbFilter`).
- **CI:** gitleaks ignores the `JwtIssuer` unit test's fixed key (`.gitleaksignore`); CodeQL gets `actions: read`.

## 0.1.0 (2026-12-14)

The first release of the template.

- **API (Yii 2, PHP 8.5, PostgreSQL 18):** a core layer with CRUD controllers (pagination, sorting, accent-insensitive search, optimistic locking, soft delete, audit log), RFC 9457 problem details, English and pt-BR messages, request ids and JSON logs; environment-only configuration.
- **Auth and users:** sign-up with email confirmation, JWT access tokens and rotating refresh tokens in an HttpOnly cookie, password reset and change, rate limits, roles and `<resource>:<action>` permissions, the users admin and `/api/users/me`.
- **OpenAPI 3.1** generated from attributes and committed, browsable at `/api/docs` in development.
- **Angular 22 app:** sign-in and account pages, profile, users admin; Signal Forms, Spartan UI on Tailwind 4, light and dark themes, URL-driven server-side tables, types generated from the API's description.
- **Docker Compose** for development; production images (`web`: nginx with the built app; `api`: PHP-FPM) with a deploy Compose file, a migrate job and a smoke test.
- **CI:** backend, frontend and image workflows, Gitflow and Conventional Commits checks, gitleaks, CodeQL, Dependabot; images pushed to GHCR from `main`.
- **Docs:** getting started, a step-by-step feature guide, twelve ADRs, `USAGE.md`, `AGENTS.md`, and `scripts/rename-template.sh`.
