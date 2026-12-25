# Backend

The Yii2 REST API. It runs in Docker (`compose.yaml` at the repository root): PHP 8.5 FPM in the `api` container, behind `nginx` on <http://localhost:8080>. Every route lives under `/api`.

Run PHP, Composer and `./yii` **inside the `api` container**, so they use its PHP version and extensions:

```bash
docker compose exec api composer install
docker compose exec api composer check          # composer validate + code style + PHPStan + Rector (what CI runs)
docker compose exec api composer test           # migrate the test database, run the Unit and Functional suites
docker compose exec api composer openapi        # write openapi/openapi.json from the attributes (commit it)
docker compose exec api composer cs:fix         # fix code style (PHP-CS-Fixer, PER-CS)
docker compose exec api composer rector:fix     # apply Rector's changes
docker compose exec api ./yii migrate           # apply migrations (also done when the container starts)
docker compose exec api ./yii migrate/create 'app\migrations\CreatePostTable'   # a table with the core columns
docker compose exec api ./yii gii/model --tableName=post --modelClass=Post --ns='app\core\models'
docker compose exec api ./yii rbac/sync         # write the Role and Permission enums to the RBAC tables
docker compose exec api ./yii seed/admin        # create the admin (ADMIN_EMAIL, ADMIN_PASSWORD, ADMIN_NAME) when missing
docker compose exec api ./yii token/prune       # delete expired and revoked refresh tokens (daily in production)
```

## Layout

| Folder | What goes there |
| --- | --- |
| `config/` | `common.php` (shared by both applications: db, cache, mailer, log, i18n, auth), `web.php` (the API), `console.php` (`./yii`), `routes.php` (every route, the API reference's included), `params.php`; Gii's settings are in `common.php`, in development only |
| `controllers/` | The API's own controllers (`site`, `docs`) |
| `modules/<feature>/` | A feature's web code (`auth`, `users`): `controllers/`, `requests/` input models, `searches/`, `resources/` |
| `core/` | Everything that isn't web code (below): the framework layer, and the models, enums and services the API and the console share ([ADR 018](../docs/adr/018-models-enums-and-services-in-core.md)) |
| `commands/` | The console's controllers (`./yii openapi`, `rbac`, `seed`, `token`) |
| `migrations/` | Namespaced migrations (`app\migrations\M<yymmddhhmmss><Name>`); `templates/` holds what `./yii migrate/create` writes |
| `mail/` | Email views |
| `web/` | `index.php`, the API's entry point (`yii` is the console's) |
| `runtime/` | Logs, caches and the debug panel's data (not committed) |
| `tests/` | Codeception: `Unit/`, `Functional/`, and `Support/` (testers, test-only models and endpoints in `App/`, their tables in `Migrations/`) |
| `tools/` | Development tools that aren't part of the app: `CodeStyle/`, the template's own PHP-CS-Fixer rules (not in the production image) |
| `openapi/` | `openapi.json`, the OpenAPI 3.1 description (generated; the frontend's types come from it) |
| `docker/` | The PHP image (`Dockerfile`: targets `dev`, and `prod` for production), PHP and FPM settings, the dev entrypoint, the production `migrate.sh`, the dev nginx config |

One application, two entry points: `web/index.php` merges `config/common.php` with `config/web.php`, and `yii` merges it with `config/console.php` ([ADR 013](../docs/adr/013-one-yii-application.md)). Everything is in the `app\` namespace, autoloaded through Composer's PSR-4 map (`tests\` in development); `@app` is the backend folder. Code the console runs (`domain/`, `core/`) never uses web-only classes such as `Yii::$app->request`.

## The core layer (`core`)

The framework layer every feature builds on, and the features' models, enums and services. Nothing in it reaches for `request`, `response` or the signed-in `user`.

| Folder | What it gives you |
| --- | --- |
| `models/`, `enums/`, `services/` | ActiveRecord models (`User`), backed enums (`Role`, `Permission`, `UserStatus`), services (`UserService`: registration, sign-in, password reset) |
| `auth/` | `JwtIssuer` (access tokens), `RefreshTokenService` (rotation, reuse detection), `RefreshCookie`, `OpaqueToken` (random tokens, stored hashed), `AuthorizationServiceInterface` and `RbacAuthorizationService` (a user's role and permissions, over the `authManager`) |
| `rest/` | `Controller`: JSON only, bearer-token auth except for `$noAuthActions`, `validate($model, $data)`. `ActiveController`: index/view/create/update/delete for one model, with `<resource>:read`/`:write` permissions, a `scope()` hook, pagination (`page`, `limit` ≤ 100), `sort=-name,id`, a search model, and `clone` when `$cloneable` is on. `CloneAction`: `POST /<resource>/{id}/clone`. `Serializer`: lists as `{items, total, _meta}` |
| `base/` | `SearchModel`: `q` (text search, `unaccentLike()` ignores case and accents), `fields`/`expand` checked against the model, filters in `applyFilters()`, and `deleted=only\|with` when a subclass sets `$deletedFilter` |
| `db/` | `ActiveRecord`: behaviors chosen by column (below). `ActiveQuery`: `notDeleted()`, `onlyDeleted()`, `filterDeleted()`. `Migration`: `timestampColumns()`, `blameColumns()`, `softDeleteColumns()`, `versionColumns()`, `positionColumn()`, `addPositionConstraint()` |
| `behaviors/` | `SoftDeleteBehavior`, `AuditLogBehavior` (to `audit_log`), `BooleanTypecastBehavior`, `CloneableBehavior` (copy a record and what it owns), `PositionBehavior` (a 1..n order per group) |
| `exceptions/` | `ErrorCode` (the few codes that aren't the status: `validation_failed`, `stale_record`, `internal_error`, `email_not_confirmed`), `ProblemCode` and `HasErrorCode` (what they implement), `ValidationException` (422), `StaleRecordException` (409), `EmailNotConfirmedException` (403). Everything else throws Yii's HTTP exceptions ([ADR 019](../docs/adr/019-yii-http-exceptions-and-status-codes.md)) |
| `web/` | `ResponseHandler` (every error as problem details), `RequestLog` (one log line per request), both run by the response's `beforeSend`/`afterSend` events (`config/web.php`), `CurrentUser` |
| `components/`, `log/` | `RequestId` (`X-Request-ID`), `FileTarget` (a file under `runtime/logs/`, optionally one a day), `PsrLogger` (a PSR-3 logger onto Yii's log, for libraries that take one) |
| `helpers/`, `validators/`, `filters/` | `ModelLoader` (nested request data → models), `CorsHelper`; `ArrayValidator`; `PermissionFilter`, `RateLimitFilter` (429), `RequireJsonFilter` (415) |
| `messages/` | pt-BR translations of the `app` and `app/error` categories (English is the source) |

### Models

Generate a model with Gii, `./yii gii/model --tableName=project --modelClass=Project --ns='app\core\models'` (or the Model Generator at <http://localhost:8080/gii>): it extends `app\core\db\ActiveRecord`. Keep only the rules for what a client may set ([the feature guide](../docs/adding-a-feature.md), step 2). The base class looks at the table's columns:

| Column(s) | Behavior |
| --- | --- |
| `created_at`, `updated_at` (`timestamptz`) | Set on insert and update; serialized as ISO 8601 |
| `created_by`, `updated_by` | The signed-in user's id |
| `deleted_at` | `delete()` sets it instead of deleting; `forceDelete()` deletes; `restore()` through the `softDelete` behavior |
| `version` | Optimistic locking: an update with an old `version` fails, and the API answers 409 |
| (any) | Every insert, update and delete is written to `audit_log`, unless the model sets `protected static bool $audited = false` |

### Copying and ordering records

Two behaviors a model attaches itself, in `behaviors()`:

```php
public function behaviors(): array
{
    return [
        ...parent::behaviors(),
        // $step->moveFirst(), or a PATCH {"position": 1}: the other steps of the checklist shift.
        'position' => ['class' => PositionBehavior::class, 'groupAttributes' => ['checklist_id']],
        // $step->cloneRecord(['name' => 'Copy']): the step and its notes, in one transaction.
        'cloneable' => ['class' => CloneableBehavior::class, 'relations' => ['notes']],
    ];
}
```

- **`PositionBehavior`** keeps `position` as 1..n within each group: a new row goes where it asks or last; a saved `position` moves it, shifting the rows in between; a delete closes the gap. Its column is `$this->positionColumn()` in the migration, with `$this->addPositionConstraint('{{%step}}', ['checklist_id'])` (unique, checked at commit) to catch any duplicate. Each change runs in a transaction with an advisory lock on the group. Rows it shifts don't get a new `version`.
- **`CloneableBehavior`** copies the columns (not the primary key, timestamps, blame, `deleted_at`, `version`, the position, or `$except`) and the records of each relation in `$relations`, which must point at this record's key. Related records with their own behavior bring theirs. An invalid copy throws a 422 and saves nothing. On the API, set `public bool $cloneable = true;` on the controller and add `'extraPatterns' => ['POST {id}/clone' => 'clone']` to its route: it needs `<resource>:write`, takes the copy's changes in the body, and answers 201.

### Errors

Every error response is [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457) problem details (`application/problem+json`):

```json
{"type": "about:blank", "title": "Unprocessable entity", "status": 422, "detail": "The data is invalid.",
 "code": "validation_failed", "requestId": "7f3c…", "errors": {"name": ["Name cannot be blank."]}}
```

Throw an exception; don't build the response. Messages a client sees go through `Yii::t()` and follow `Accept-Language` (`en-US`, `pt-BR`). An unexpected error is a 500 whose message is never sent (it is in the logs, under the same `requestId`).

### Auth

Requests carry an access token, `Authorization: Bearer <jwt>`: HS256 with `JWT_SECRET`, valid 15 minutes, claims `sub` (user id) and `tv` (the user's `token_version`). The user is looked up on every request, so a disabled user, or one whose `token_version` moved on (password set, disabled, deleted), is signed out on their next request.

| Endpoint (POST, under `/api/auth`) | What it does |
| --- | --- |
| `register` → 202 | Creates an inactive user and emails a confirmation link (`APP_URL/auth/confirm-email#token=…`; the token is in the fragment, which no server logs) |
| `confirm-email` → 204, `resend-confirmation` → 202 | Activates the user; sends the link again (always 202) |
| `login` → 200 | `{access_token, token_type, expires_in}`, and the refresh token as an HttpOnly cookie (path `/api/auth`, `SameSite=Strict`) |
| `refresh` → 200 | Trades the cookie for a new access token and a new cookie (rotation). A rotated token used again after 30 seconds revokes its whole family |
| `logout` → 204 | Revokes the session's refresh tokens and clears the cookie |
| `forgot-password` → 202, `reset-password` → 204 | Emails a one-hour reset link (always 202); sets the password and ends every session |
| `change-password` → 200 | Signed in: checks `current_password`, ends every other session, returns new tokens |

`refresh` and `logout` only accept a JSON body (CSRF protection for the cookie). Clients that aren't browsers send `"client": "cli"` to `login` (or `change-password`) and get `refresh_token` in the body, then send it as `refresh_token` to `refresh` and `logout`.

Users have one role (`app\core\enums\Role`: `admin`, `user`), each a set of permissions (`Permission`: `users:read`, `users:write`). `GET /api/users/me` returns the profile with `role` and `permissions`; `PATCH /api/users/me` changes the name. `/api/users` is the admin (users:read, users:write): list with `q`, `status`, `role`, `?expand=role,permissions`; create and update take `name`, `email`, `password`, `status`, `role`.

### OpenAPI

`openapi/openapi.json` describes every endpoint. It is generated from [swagger-php](https://zircote.github.io/swagger-php/)'s spec attributes (`use OpenApi\Spec as OAS;`; the classic `OpenApi\Attributes` are deprecated) and committed, so a change to the API shows up in review, and the frontend generates its types from it:

- operations (`#[OAS\Operation\Get]`, `#[OAS\Operation\Post]`...) on the controller actions; for `ActiveController`, on the controller class;
- shapes (`#[OAS\Schema]`, its fields as `new OAS\Property(property: 'name', schema: new OAS\Schema(type: 'string'))`) on the models and request models, or on a class in `modules/<feature>/resources/` when the response is not a model;
- the root, `ProblemDetails`, `PageMeta` and the shared responses and parameters in `core/openapi/` (`ref: Components::NOT_FOUND`, `ref: '#/components/parameters/page'`). A reusable component is named with `component:`.

Descriptions come from the attributes only: PHP docblocks are for PHP readers and don't reach the description.

Run `composer openapi` after changing an endpoint. `composer check` fails when the file is out of date (and on any swagger-php warning); `OpenApiTest` fails when an action has no operation, or an operation reaches no action. The API reference is at `/api/docs` (Scalar; <http://localhost:8080/api/docs> in development, built live from the code) in every environment; outside development it serves the committed `openapi/openapi.json`, which the production image carries ([ADR 022](../docs/adr/022-api-reference-in-production.md)).

### Logs

The API logs to files in `runtime/logs/`, one a day per kind: `error/`, `warning/` (both with the query string), `request/` (one line per request), and `debug/` (warnings logged under the `debug` category), as `<yyyymmdd>_app.log`. In production they are on the `logs` volume (`deploy/compose.prod.yaml`), so they survive a deploy ([ADR 021](../docs/adr/021-log-files-on-a-volume.md)). Apart from that query string, no log target records request variables: `$_SERVER` holds the environment and its secrets, and the cookies hold the refresh token.

## Configuration

Settings come from environment variables, read with `env('NAME')` from `GlobalFunctions.php`. Every one is required: `env()` throws when a variable isn't set, and the code writes no defaults (`env('APP_NAME')`, `(int) env('ACCESS_TOKEN_TTL')`). `compose.yaml` and `deploy/compose.prod.yaml` pass them all; the database is one `DB_DSN` (`DB_TEST_DSN` for the tests). To run PHP outside Compose, copy `.env.example` to `.env`: the entry points (`web/index.php`, `yii`, `tests/_bootstrap.php`) load it, and a variable that is already set always wins over it. The images never contain it, and there are no `*-local.php` files ([ADR 014](../docs/adr/014-env-function-and-dotenv.md), [ADR 020](../docs/adr/020-required-environment-variables.md)).

`YII_ENV` (`dev`, `test`, `prod`) and `YII_DEBUG` come from the environment too, defined by the entry points. In `dev`, the debug panel (`/debug`) and Gii (`/gii`) are on, open to any address (the development ports bind to 127.0.0.1).

## Tests

`composer test` sets `YII_ENV=test`, which points the app at the test database (`DB_TEST_DSN`, `<DB_NAME>_test`), applies the migrations there (including `tests/Support/Migrations`), and runs both suites. Each test runs inside a transaction that is rolled back.

- `Unit`: classes on their own, with the database (`tests/Unit/*Test.php`).
- `Functional`: HTTP requests through the whole app, in-process (`tests/Functional/*Cest.php`). `$I->amSignedInAs(Role::Admin)` or `$I->amSignedInWith('x:read')` signs in as a new user; `$I->grabJson()` decodes the response.

The test app (`tests/_config/test.php`) is the API plus test-only users, permissions and endpoints from `tests/Support/App`.

## Static analysis

PHPStan runs at level 8 (`phpstan.neon`). `Yii::$app` is typed as nullable, so code that needs a component asks for it with its type, `Instance::ensure('db', Connection::class)`, instead of reading `Yii::$app->db`.
