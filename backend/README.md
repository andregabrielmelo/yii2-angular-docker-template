# Backend

The Yii2 REST API. It runs in Docker (`compose.yaml` at the repository root): PHP 8.5 FPM in the `api` container, behind `nginx` on <http://localhost:8080>. Every route lives under `/api`. The stack's versions and docs (the Yii 2 guide and API, the PHP manual, PostgreSQL, the tools) are in [Stack and references](../docs/references.md#backend).

Run PHP, Composer and `./yii` **inside the `api` container**, so they use its PHP version and extensions:

```bash
docker compose exec api composer install
docker compose exec api composer check          # composer validate + code style + PHPStan + Rector (what CI runs)
docker compose exec api composer test           # migrate the test database (tests/bin/yii), run the Unit and Functional suites
docker compose exec api composer cs:fix         # fix code style (PHP-CS-Fixer, PER-CS)
docker compose exec api composer rector:fix     # apply Rector's changes
docker compose exec api ./yii migrate           # apply migrations (also done when the container starts)
docker compose exec api ./yii migrate/create 'app\migrations\CreatePostTable'   # a table with the core columns
docker compose exec api ./yii gii/model --tableName=post --modelClass=Post --ns='app\core\models'
docker compose exec api ./yii rbac/sync         # write the Role and Permission enums to the RBAC tables
```

## Layout

| Folder | What goes there |
| --- | --- |
| `config/` | `common.php` (shared by both applications: db, cache, mailer, log, i18n, auth), `web.php` (the API), `console.php` (`./yii`), `test.php` (the tests), `routes.php` (every route), `params.php`; Gii's settings are in `common.php`, in development only |
| `controllers/` | The API's own controllers (`site`) |
| `modules/v1/` | The endpoints: `Module.php` lists the controllers, and each feature has a folder (`auth/`, `users/`) with `controllers/`, `requests/` input models and `searches/` ([ADR 008](../docs/adr/008-unversioned-urls-and-the-v1-module.md)) |
| `core/` | Everything that isn't web code (below): the framework layer, and the models, enums and services the API and the console share ([ADR 002](../docs/adr/002-one-yii-application.md)) |
| `commands/` | The console's controllers (`rbac`) |
| `migrations/` | Namespaced migrations (`app\migrations\M<yymmddhhmmss><Name>`); `templates/` holds what `./yii migrate/create` writes |
| `mail/` | Email views |
| `web/` | `index.php`, the API's entry point (`yii` is the console's) |
| `runtime/` | Logs, caches and the debug panel's data (not committed) |
| `tests/` | Codeception: `Unit/`, `Functional/`, `Support/` (testers, test-only models and endpoints in `App/`, their tables in `Migrations/`), and `bin/yii`, the console on the test database |
| `tools/` | Development tools that aren't part of the app: `CodeStyle/`, the template's own PHP-CS-Fixer rules (not in the production image) |
| `stubs/` | For PHPStan only: `Application.php`, the type of `Yii::$app` with the app's components |
| `docker/` | The PHP image (`Dockerfile`: targets `dev`, and `prod` for production), PHP and FPM settings, the dev entrypoint, the production `migrate.sh`, the dev nginx config |

One application, two entry points: `web/index.php` merges `config/common.php` with `config/web.php`, and `yii` merges it with `config/console.php` ([ADR 002](../docs/adr/002-one-yii-application.md)). Everything is in the `app\` namespace, autoloaded through Composer's PSR-4 map (`tests\` in development); `@app` is the backend folder. Code the console runs (`core/`) never uses web-only classes such as `Yii::$app->request`.

## The core layer (`core`)

The framework layer every feature builds on, and the features' models, enums and services. Nothing in it reaches for `request`, `response` or the signed-in `user`.

| Folder | What it gives you |
| --- | --- |
| `models/`, `enums/`, `services/` | ActiveRecord models (`User`: its `roles` and `permissions` are RBAC assignments; `AuditLog`: the `audit_log` rows `AuditLogBehavior` writes), backed enums (`Role`, `Permission`, `UserStatus`; the `Values` trait gives each a `values()` list), services behind interfaces bound in `config/common.php` (`UserServiceInterface`, implemented by `UserService`: registration, sign-in, password reset, and the access token) |
| `auth/` | `Jwt` (the `jwt` component: signs and verifies access tokens), `JwtHttpBearerAuth` (the bearer-token filter every `Controller` uses), `OpaqueToken` (random tokens, stored hashed), `SystemClock` |
| `rest/` | `Controller`: JSON (or XML on request), bearer-token auth except for `$noAuthActions`, Yii's `RateLimiter` for signed-in users, `validate($model, $data)`, Yii's `Serializer` (lists as `{items, _links, _meta}`), and a model returned with errors as a 422. `ActiveController`: Yii's index/view/create/update/delete/options actions for one model, with `<resource>:read`/`:write` permissions (Yii's `AccessControl`; `checkAccess()` for rules about one record), pagination (`page`, `limit` ≤ 100), `sort=-name,id`, and a search model |
| `base/` | `SearchModel`: `q` (text search, `unaccentLike()` ignores case and accents), `fields`/`expand` checked against the model, filters in `applyFilters()`; soft-deleted rows are left out. `EventBootstrap`: attaches the request logging |
| `db/` | `ActiveRecord`: the same behaviors for every model (below), `softDelete()`, `hardDelete()`, `safeDelete()`. `ActiveQuery`: the soft-delete scopes `notDeleted()` (what `find()` starts with), `deleted()` and `withDeleted()`. `Migration`: `timestampColumns()`, `blameColumns()`, `softDeleteColumns()`, `versionColumns()`, `positionColumn()`, `addPositionConstraint()` |
| `behaviors/` | `SoftDeleteBehavior`, `AuditLogBehavior` (writes `AuditLog` rows), `BooleanTypecastBehavior`, `CloneableBehavior` (copy a record and what it owns), `PositionBehavior` (a 1..n order per group), `RequestLoggerBehavior` (one log line per request, and the `X-Request-ID` header) |
| `exceptions/` | `ErrorCode` (the few codes that aren't the status: `validation_failed`, `email_not_confirmed`), `HasErrorCode` (what the exceptions with a code implement), `ValidationException` (422), `EmailNotConfirmedException` (403). Everything else throws Yii's HTTP exceptions ([ADR 010](../docs/adr/010-problem-details-errors.md)) |
| `web/` | `ErrorHandler`: every error as problem details, a `StaleObjectException` as a 409 |
| `components/`, `log/` | `RequestId` (`X-Request-ID`), `FileTarget` (a file under `runtime/logs/`, optionally one a day) |
| `helpers/` | `CorsHelper` (the origins in `CORS_ALLOWED_ORIGINS`, empty by default), `DateHelper` (a stored timestamp as ISO 8601 in the app's time zone, and back) |
| `messages/` | pt-BR translations of the `app` and `app/error` categories (English is the source) |

### Models

Generate a model with Gii, `./yii gii/model --tableName=project --modelClass=Project --ns='app\core\models'` (or the Model Generator at <http://localhost:8080/gii>). Its template, `tools/gii/model/model.php`, writes a final class on `app\core\db\ActiveRecord` with `fields()` (timestamps through `DateHelper`, secret-looking columns and `deleted_at` left out) and `optimisticLock()` when the table has a `version` column. The template also writes a `behaviors()` that unsets what the table has no columns for. Keep only the rules for what a client may set, and the fields clients need ([the feature guide](../docs/adding-a-feature.md), step 2).

`ActiveRecord::behaviors()` returns the same list for every model, for the columns the migration template gives every table (`Migration`'s column sets):

| Key | Columns | Behavior |
| --- | --- | --- |
| `BooleanTypecastBehavior::NAME` | (`boolean` rules) | Booleans typecast after find |
| `timestamp` | `created_at`, `updated_at` (`timestamptz`) | Set on insert and update |
| `blameable` | `created_by`, `updated_by` | The signed-in user's id (null in the console) |
| `SoftDeleteBehavior::NAME` | `deleted_at` | `delete()` and `softDelete()` set it instead of deleting; `hardDelete()` deletes; `safeDelete()` deletes unless a foreign key points at the row, then soft-deletes; `find()` leaves the row out; `$model->softDeleteBehavior->restore()` clears it (below) |
| `AuditLogBehavior::NAME` | (any) | Every insert, update and delete is written to `audit_log` |

A model whose table lacks a behavior's columns, or that isn't audited, unsets it; one left by mistake fails on the first save or query, naming the column:

```php
public function behaviors(): array
{
    $behaviors = parent::behaviors();
    unset($behaviors['blameable'], $behaviors[AuditLogBehavior::NAME]);

    return $behaviors;
}
```

A `version` column starts at 0; with `optimisticLock()` returning `'version'` (Gii writes it), an update with an old `version` throws `StaleObjectException`, and the API answers 409. Every core behavior has a `NAME` constant, its key in `behaviors()`. A new model doesn't load its columns' defaults: call `loadDefaultValues()`, or `refresh()` after saving, when you need them (a soft-delete flag especially: a `null` flag isn't its restore value, so the record looks deleted until it's set).

### Soft delete

`SoftDeleteBehavior` (`SoftDeleteBehavior::NAME`, read as `$model->softDeleteBehavior`) changes records: `delete()` sets `deleted_at`, `restore()` clears it. Each change runs in a transaction, saves the behavior's attributes and its `touchAttributes` (`updated_at` and `updated_by`, so timestamps and blame change too; `version` too, when the model locks), and raises a cancellable before event and an after event (`AfterSaveEvent`). To use other columns, replace the behavior after `...parent::behaviors()`:

```php
SoftDeleteBehavior::NAME => [
    'class' => SoftDeleteBehavior::class,
    'softDeleteAttributeValues' => ['is_deleted' => true],
    'restoreAttributeValues' => ['is_deleted' => false],
],
```

- **Values** are scalars, null, backed enums (stored as their value) or closures taking the model. Give both lists, there are no defaults: a missing list or restore value throws `InvalidConfigException` when the model is created, an unknown attribute when it's first used.
- **Removing rows** is the model's or the service's choice, not the behavior's: `hardDelete()` always deletes, `softDelete()` always soft-deletes (and throws without soft delete), and `ActiveRecord::safeDelete()` deletes unless a foreign key still points at the row (`IntegrityException`), then soft-deletes. A model that must sometimes delete for real overrides `delete()` and calls `hardDelete()`.
- **Events**: `SoftDeleteBehavior::EVENT_BEFORE_SOFT_DELETE` and `EVENT_BEFORE_RESTORE` (a `ModelEvent`: set `$isValid = false` to cancel), `EVENT_AFTER_SOFT_DELETE` and `EVENT_AFTER_RESTORE` (an `AfterSaveEvent` with the old values), raised on the model.

`ActiveQuery` selects them. `find()` starts with `notDeleted()`, so relations (lazy and `with()`), `findOne()`, validators, `SearchModel` and the REST actions never see a soft-deleted row unless asked:

```php
Project::find()->all();                // rows that aren't deleted
Project::find()->deleted()->all();     // only deleted rows
Project::find()->withDeleted()->all(); // every row
```

- **Each scope replaces the previous one**, so `find()->deleted()` means deleted rows, not "deleted and not deleted". A clone keeps its scope.
- **Conditions** come from the behavior: `notDeleted()` matches the restore values; `deleted()` matches the soft-delete values, and an attribute set by a closure (a time) as `IS NOT NULL`, which needs its restore value to be null. `NOT notDeleted` is never assumed: with a status, an `archived` row is in neither scope. Set `deletedCondition` or `notDeletedCondition` on the behavior when that isn't the right predicate (`'notDeletedCondition' => ['not', ['status' => 'deleted']]`). Several attributes combine.
- **Joins**: the scope is a condition in the ON slot. A primary query adds it to WHERE, and `joinWith()` puts a soft-deletable relation's scope in the JOIN's ON, so a deleted related row doesn't join. Its columns are qualified with the query's alias, and `alias()` (also `joinWith('item i')`) re-qualifies them.
- **Limits**: add ON conditions with `andOnCondition()` (`onCondition()` replaces the scope, `orOnCondition()` would OR it); rename the table with `alias()`, not `from()`; `updateAll()` and `deleteAll()` aren't scoped.
- On a model without soft delete, `notDeleted()` and `withDeleted()` change nothing and `deleted()` matches nothing.

### Copying and ordering records

Two behaviors a model attaches itself, in `behaviors()`:

```php
public function behaviors(): array
{
    return [
        ...parent::behaviors(),
        // $step->moveFirst(), or a PATCH {"position": 1}: the other steps of the checklist shift.
        PositionBehavior::NAME => ['class' => PositionBehavior::class, 'groupAttributes' => ['checklist_id']],
        // $step->cloneActiveRecord(['name' => 'Copy']): the step and its notes, in one transaction.
        CloneableBehavior::NAME => ['class' => CloneableBehavior::class, 'relations' => ['notes']],
    ];
}
```

- **`PositionBehavior`** keeps `position` as 1..n within each group: a new row goes where it asks or last; a saved `position` moves it, shifting the rows in between; a delete closes the gap. `moveTo()`, `moveFirst()`, `moveLast()`, `movePrevious()` and `moveNext()` do the same from code (false when the row didn't move), and `currentPosition`, `countGroupRecords`, `isFirst`, `isLast`, `findPrevious()`, `findNext()`, `findFirst()` and `findLast()` read its neighbours. Its column is `$this->positionColumn()` in the migration, with `$this->addPositionConstraint('{{%step}}', ['checklist_id'])` (unique, checked at commit) to catch any duplicate. Each change takes an advisory lock on the group until the transaction ends, so the model's `transactions()` returns `[self::SCENARIO_DEFAULT => self::OP_ALL]` (a change outside a transaction throws). Rows it shifts don't get a new `version`.
- **`CloneableBehavior`** copies `$fields` (every column when empty), but not the primary key nor what the model's other behaviors set (timestamps, blame, the soft-delete columns, the position) or its `optimisticLock()` column, and the visible records of each relation in `$relations`, which must point at this record's key. Related records with their own behavior bring theirs. An invalid copy throws a 422 that says which record failed (`steps.1.name`), and saves nothing; a `EVENT_BEFORE_CLONE` handler can cancel it. There is no clone endpoint: call `cloneActiveRecord()` from a service or an action of your own.

### Errors

Every error response is [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457) problem details (`application/problem+json`):

```json
{"type": "about:blank", "title": "Unprocessable entity", "status": 422, "detail": "The data is invalid.",
 "code": "validation_failed", "requestId": "7f3c…", "errors": {"name": ["Name cannot be blank."]}}
```

Throw an exception; don't build the response. Messages a client sees go through `Yii::t()` and follow `Accept-Language` (`en-US`, `pt-BR`). An unexpected error is a 500 whose message is never sent (it is in the logs, under the same `requestId`).

### Auth

Requests carry an access token, `Authorization: Bearer <jwt>`: HS256 with `JWT_SECRET`, valid 24 hours (`ACCESS_TOKEN_TTL`), claim `sub` (the user id). It is the only token, and nothing about it is stored ([ADR 011](../docs/adr/011-one-jwt-in-local-storage.md)): it can't be revoked, but the user is looked up on every request, so a disabled or deleted user is refused on their next one.

| Endpoint (POST, under `/api/auth`) | What it does |
| --- | --- |
| `register` → 202 | Creates an inactive user and emails a confirmation link (`APP_URL/auth/confirm-email#token=…`; the token is in the fragment, which no server logs) |
| `confirm-email` → 204, `resend-confirmation` → 202 | Activates the user; sends the link again (always 202) |
| `login` → 200 | `{access_token, token_type, expires_in}` |
| `refresh` → 200 | Signed in: a new access token for a still-valid one |
| `forgot-password` → 202, `reset-password` → 204 | Emails a one-hour reset link (always 202); sets the password |
| `change-password` → 204 | Signed in: checks `current_password`, sets the password; the token keeps working |

There is no logout endpoint: a client signs out by forgetting its token.

Users have one or more roles (`app\core\enums\Role`: `admin`, `user`), each a set of permissions (`Permission`: `users:read`, `users:write`); a user has the permissions of all their roles. `GET /api/users/me` returns the profile with `roles` and `permissions`; `PATCH /api/users/me` changes the name. `/api/users` is the admin (users:read, users:write): list with `q`, `status`, `role` (users who have it), `?expand=roles,permissions`; create and update take `name`, `email`, `password`, `status`, `roles` (the whole list).

### API description

There is no OpenAPI description for now ([ADR 009](../docs/adr/009-snake-case-json-and-hand-written-types.md)): an endpoint is its route, its action and its models, and the frontend's types mirror `fields()` and the request models by hand. A generator that reads the PHP types and docblocks is an open item in [`TODO.md`](../TODO.md).

### Logs

The API logs to files in `runtime/logs/`, one a day per kind: `error/`, `warning/` (both with the query string), `request/` (one line per request), and `debug/` (warnings logged under the `debug` category), as `<yyyymmdd>_app.log`. In production they are on the `logs` volume (`deploy/compose.prod.yaml`), so they survive a deploy ([ADR 013](../docs/adr/013-log-files-on-a-volume.md)). Apart from that query string, no log target records request variables: bodies hold passwords and tokens, and `$_SERVER` and `$_ENV` the secrets.

## Configuration

Settings come from environment variables, read with `env('NAME')` from `GlobalFunctions.php`. Every one is required: `env()` throws when a variable isn't set, and the code writes no defaults (`env('APP_NAME')`, `(int) env('ACCESS_TOKEN_TTL')`). `compose.yaml` and `deploy/compose.prod.yaml` pass them all; the database is one `DB_DSN` (`DB_TEST_DSN` for the tests). To run PHP outside Compose, copy `.env.example` to `.env`: the entry points (`web/index.php`, `yii`, `tests/_bootstrap.php`) load it, and a variable that is already set always wins over it. The images never contain it, and there are no `*-local.php` files ([ADR 006](../docs/adr/006-configuration-from-required-environment-variables.md)).

`YII_ENV` (`dev`, `test`, `prod`) and `YII_DEBUG` come from the environment too, defined by the entry points. In `dev`, the debug panel (`/debug`) and Gii (`/gii`) are on, open to any address (the development ports bind to 127.0.0.1).

## Tests

`composer test` applies the migrations to the test database (`DB_TEST_DSN`, `<DB_NAME>_test`) with `tests/bin/yii`, which also applies `tests/Support/Migrations`, syncs the RBAC tables, and runs both suites. `tests/_bootstrap.php`, which both load, sets `DB_DSN` to `DB_TEST_DSN`, so the app always reads `DB_DSN` and the tests can't reach the development database. The suites run `config/test.php`. Each test runs inside a transaction that is rolled back.

- `Unit`: classes on their own, with the database (`tests/Unit/*Test.php`).
- `Functional`: HTTP requests through the whole app, in-process (`tests/Functional/*Cest.php`). `$I->amSignedInAs(Role::Admin)` or `$I->amSignedInWith('x:read')` signs in as a new user; `$I->grabJson()` decodes the response.

The test app (`tests/_config/test.php`) is `config/test.php` plus the test-only endpoints from `tests/Support/App`.

## Static analysis

PHPStan runs at level 8 (`phpstan.neon`). Code reads components as `Yii::$app->db`: `phpstan-bootstrap.php` types `Yii::$app` as `stubs/Application.php`, the web application with the components `config/` adds (`jwt`, `requestId`...). Add a `@property-read` line there for a new component.
