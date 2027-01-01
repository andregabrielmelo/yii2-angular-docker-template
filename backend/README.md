# Backend

The Yii2 REST API. It runs in Docker (`compose.yaml` at the repository root): PHP 8.5 FPM in the `api` container, behind `nginx` on <http://localhost:8080>. Every route lives under `/api`. The stack's versions and docs (the Yii 2 guide and API, the PHP manual, PostgreSQL, the tools) are in [Stack and references](../docs/references.md#backend).

Run PHP, Composer and `bin/yii` **inside the `api` container**, so they use its PHP version and extensions:

```bash
docker compose exec api composer install
docker compose exec api composer check          # composer validate + normalize + code style + PHPStan + PHPMD + Rector + deps (what CI runs)
docker compose exec api composer test           # migrate the test database (tests/bin/yii), run the Unit and Functional suites
docker compose exec api composer cs:fix         # fix code style (PHP-CS-Fixer, PER-CS)
docker compose exec api composer rector:fix     # apply Rector's changes
docker compose exec api bin/yii migrate         # apply migrations (also done when the container starts)
docker compose exec api bin/yii migrate/create 'app\migrations\CreatePostTable' # a table with the core columns
docker compose exec api bin/yii gii/model --tableName=post --modelClass=Post --ns='app\domain\posts\models' --queryNs='app\domain\posts\queries'
docker compose exec api bin/yii rbac/sync       # write the Role and Permission enums to the RBAC tables
```

## Layout

The folders follow [pds/skeleton](https://github.com/php-pds/skeleton) ([ADR 005](../docs/adr/005-backend-layout.md)): classes in `src/`, the web root in `public/`, the console in `bin/`, files that aren't classes in `resources/`.

| Folder | What goes there |
| --- | --- |
| `src/` | Every class, in the `app\` namespace (`"app\\": "src/"`; `@app` is this folder), and `GlobalFunctions.php` (`env()`) |
| `src/controllers/` | The API's own controllers (`site`) |
| `src/modules/v1/` | The endpoints: `Module.php` lists the controllers, and each feature has a folder (`auth/`, `users/`) with `controllers/`, `requests/` input models and `searches/` ([ADR 009](../docs/adr/009-versioned-urls.md)) |
| `src/core/` | The framework layer (below): what extends Yii, with no knowledge of any feature |
| `src/domain/` | The features' code, a folder per feature split by kind: `models/`, `queries/`, `services/`, `enums/`, `exceptions/` (below) |
| `src/commands/` | The console's controllers (`rbac`, `user`) |
| `src/migrations/` | Namespaced migrations (`app\migrations\M<yymmddhhmmss><Name>`) |
| `config/` | `common.php` (shared by both applications: db, mailer, log, i18n, auth, and the `vendorPath`, `runtimePath` and `@resources` the root folders need), `web.php` (the API, with the APCu cache ([ADR 016](../docs/adr/016-apcu-cache.md))), `console.php` (`bin/yii`, with an `ArrayCache`), `routes.php` (every route), `params.php`; Gii's settings are in `common.php`, in development only |
| `public/` | The document root, and the only folder the web server serves: `index.php`, the API's entry point, and `assets/` (the debug panel's, published by Yii) |
| `bin/` | `yii`, the console's entry point |
| `resources/` | `@resources`: what the app and its generators read that isn't a class. `mail/` (email views), `messages/pt-BR/` (translations of the `app` and `app/error` categories; English is the source), `templates/migration/` (what `bin/yii migrate/create` writes), `templates/gii/model/` (Gii's model template) |
| `runtime/` | `@runtime`: logs, caches and the debug panel's data (not committed) |
| `tests/` | PHPUnit (`phpunit.xml.dist`): `bootstrap.php`, `config.php` (the test app), `Unit/`, `Functional/`, `Support/` (`TestCase`, `ApiTestCase` and its `TestResponse`, `TestMailer`; test-only models and endpoints in `App/`, their tables in `Migrations/`), and `bin/yii`, the console on the test database |
| `tools/` | Development tools that aren't part of the app (not in the production image): `CodeStyle/`, the template's own PHP-CS-Fixer rules; `phpstan/`, PHPStan's `bootstrap.php` and `config.php` (what yii2-extensions/phpstan types: the components' classes, `params`, the behaviors each model attaches) |
| `docker/` | The PHP image (`Dockerfile`: targets `dev`, and `prod` for production), PHP and FPM settings, the dev entrypoint, the production `migrate.sh`, the dev nginx config |

The tools' configs (`composer.json`, `phpstan.neon`, `rector.php`, `.php-cs-fixer.dist.php`, `phpmd.xml`, `phpunit.xml.dist`...) stay at the root, where the tools look for them.

One application, two entry points: `public/index.php` merges `config/common.php` with `config/web.php`, and `bin/yii` merges it with `config/console.php` ([ADR 005](../docs/adr/005-backend-layout.md)). Everything is in the `app\` namespace, autoloaded through Composer's PSR-4 map (`tests\` and `tools\` in development only). `@app` is `src/`, never the backend folder: Yii finds the migrations, the commands and Gii's output by their namespace through it. Dependencies go one way: `modules/` and `commands/` use `domain/`, which uses `core/` (PHPStan's `disallowedNamespaces` checks it). Code the console runs (`core/`, `domain/`) never uses web-only classes such as `Yii::$app->request`.

## The core layer (`src/core`)

The framework layer every feature builds on. It names no class of `domain/` or `modules/`, and nothing in it reaches for `request`, `response` or the signed-in `user`.

| Folder | What it gives you |
| --- | --- |
| `models/`, `enums/` | `AuditLog` (the `audit_log` rows `AuditLogBehavior` writes), and the `Values` trait, which gives a backed enum a `values()` list |
| `auth/` | `Jwt` (the `jwt` component: signs and verifies access tokens), `JwtHttpBearerAuth` (the bearer-token filter every `Controller` uses), `OpaqueToken` (random tokens, stored hashed), `SystemClock` |
| `rest/` | `Controller`: JSON (or XML on request), bearer-token auth except for `$noAuthActions`, Yii's `RateLimiter` for signed-in users, `validate($model, $data)`, Yii's `Serializer` (lists as `{items, _links, _meta}`), and a model returned with errors as a 422. `ActiveController`: Yii's index/view/create/update/delete/options actions for one model, on the rows `query()` returns (override it to hide some), with `<resource>:read`/`:write` permissions (Yii's `AccessControl`; `checkAccess()` for rules about one record), pagination (`page`, `limit` ≤ 100), `sort=-name,id`, and a search model. `RestoreAction`: `POST …/{id}/restore` for a soft-deleted record, opt-in ([ADR 018](../docs/adr/018-behaviors-and-soft-delete.md)) |
| `base/` | `SearchModel`: loads and validates a list's query string, with `q` (at most 200 characters); a subclass adds its filters and builds the query in `query()`, matching `q` with `textMatches()` (case and accents ignored: `unaccent` and `ILIKE`, wildcards taken literally). `fields` and `expand` only shape the JSON (Yii's serializer); the query reads every column |
| `db/` | `ActiveRecord`: the same behaviors for every model (below); `find()` and `delete()` are Yii's: every row, and a real delete. `Migration`: `timestampColumns()`, `blameColumns()`, `versionColumns()`, `positionColumn()`, `addPositionConstraint()` |
| `behaviors/` | Each works on its own, on any Yii ActiveRecord, and knows no other behavior: `AuditLogBehavior` (writes `AuditLog` rows), `BooleanTypecastBehavior`, `CloneableBehavior` (copy a record and what it owns), `PositionBehavior` (a 1..n order per group), `SoftDeleteBehavior` and `SoftDeleteQueryBehavior` (opt-in soft delete on `deleted_at`: `softDelete()`, `restore()`, and the `notDeleted()`/`deleted()` scopes; `User` uses them), `RequestLoggerBehavior` (one log line per request, and the `X-Request-ID` header; attached to the `response` component in `config/web.php`) |
| `exceptions/` | `ErrorCode` (the int codes a client tells apart: `EmailNotConfirmed = 1`, `ValidationFailed = 2`), `ValidationException` (422). Everything else throws Yii's HTTP exceptions ([ADR 011](../docs/adr/011-yii-error-format.md)) |
| `web/` | `ErrorHandler`: Yii's error shape plus a 422's `errors`, and a `StaleObjectException` as a 409 |
| `components/`, `log/` | `RequestId` (`X-Request-ID`), `FileTarget` (a file under `runtime/logs/`, optionally one a day) |
| `helpers/` | `CorsHelper` (the origins in `CORS_ALLOWED_ORIGINS`, empty by default), `DateHelper` (a stored timestamp as ISO 8601 in the app's time zone, and the current time as timestamptz columns take it) |

## The features (`src/domain`)

A folder per feature, `src/domain/<feature>/`, with only the kinds it needs, the namespace following the folder (`app\domain\users\models\User`). One feature ships with the template, `users`:

| Folder | What it holds |
| --- | --- |
| `users/models/`, `users/queries/` | `User`, which mirrors its table: `password_hash` and no password, read-only `roles` and `permissions` from the RBAC assignments; `UserActiveQuery`, with `byEmail()` and `active()` |
| `users/enums/` | `Role`, `Permission`, `Resource` (the `<resource>` part of each permission) and `UserStatus` |
| `users/services/` | `UserServiceInterface`, bound in `config/common.php` and implemented by `UserService`: registration, sign-in, password reset, the access token, and creating and updating users with their password and roles |
| `users/exceptions/` | `EmailNotConfirmedException` (a 403 with its own `ErrorCode`) |

### Models

Generate a model with Gii, `bin/yii gii/model --tableName=project --modelClass=Project --ns='app\domain\projects\models' --queryNs='app\domain\projects\queries'` (or the Model Generator at <http://localhost:8080/gii>). Its template, `resources/templates/gii/model/model.php`, writes a final class on `app\core\db\ActiveRecord` with `fields()` (timestamps through `DateHelper`, secret-looking columns left out) and `optimisticLock()` with a default-0 `version` rule when the table has a `version` column. The template also writes a `behaviors()` that unsets what the table has no columns for. Keep only the rules for what a client may set, and the fields clients need ([the feature guide](../docs/adding-a-feature.md), step 2).

`ActiveRecord::behaviors()` returns the same list for every model, for the columns the migration template gives every table (`Migration`'s column sets):

| Key | Columns | Behavior |
| --- | --- | --- |
| `BooleanTypecastBehavior::NAME` | (`boolean` rules) | Booleans typecast after find |
| `timestamp` | `created_at`, `updated_at` (`timestamptz`) | Set on insert and update |
| `blameable` | `created_by`, `updated_by` | The signed-in user's id (null in the console) |
| `AuditLogBehavior::NAME` | (any) | Every insert, update and delete is written to `audit_log` (`created`, `updated`, `removed`) |

A model whose table lacks a behavior's columns, or that isn't audited, unsets it; one left by mistake fails on the first save, naming the column:

```php
public function behaviors(): array
{
    $behaviors = parent::behaviors();
    unset($behaviors['blameable'], $behaviors[AuditLogBehavior::NAME]);

    return $behaviors;
}
```

A `version` column starts at 0 (the model's `[['version'], 'default', 'value' => 0]` rule, which Gii writes, sets it for a create that sends none); with `optimisticLock()` returning `'version'`, an update with an old `version` throws `StaleObjectException`, and the API answers 409. Every core behavior has a `NAME` constant, its key in `behaviors()`. A new model doesn't load its columns' defaults: call `loadDefaultValues()`, or `refresh()` after saving, when you need them.

### Copying and ordering records

Two behaviors a model attaches itself, in `behaviors()`. Like the others, neither knows about another behavior:

```php
public function behaviors(): array
{
    return [
        ...parent::behaviors(),
        // $step->moveFirst(), or a PATCH {"position": 1}: the other steps of the checklist shift.
        PositionBehavior::NAME => ['class' => PositionBehavior::class, 'groupAttributes' => ['checklist_id']],
        // $step->cloneActiveRecord(['name' => 'Copy']): the step and its notes, in one transaction.
        // A copy goes last in its checklist: its position isn't copied.
        CloneableBehavior::NAME => ['class' => CloneableBehavior::class, 'relations' => ['notes'], 'excludedAttributes' => ['position']],
    ];
}
```

- **`PositionBehavior`** keeps `position` as 1..n within each group: a new row goes where it asks or last; a saved `position` moves it, shifting the rows in between; a delete closes the gap. `moveTo()`, `moveFirst()`, `moveLast()`, `movePrevious()` and `moveNext()` do the same from code (false when the row didn't move), and `currentPosition`, `countGroupRecords`, `isFirst`, `isLast`, `findPrevious()`, `findNext()`, `findFirst()` and `findLast()` read its neighbours. Its column is `$this->positionColumn()` in the migration, with `$this->addPositionConstraint('{{%step}}', ['checklist_id'])` (unique, checked at commit) to catch any duplicate. Each change takes an advisory lock on the group until the transaction ends, so the model's `transactions()` returns `[self::SCENARIO_DEFAULT => self::OP_ALL]` (a change outside a transaction throws). Rows it shifts don't get a new `version`.
- **`CloneableBehavior`** copies `$fields` (every column when empty), but not the primary key, the `optimisticLock()` column or `$excludedAttributes`, and the records each relation in `$relations` returns, which must point at this record's key. It doesn't look at the other behaviors: Yii's timestamp and blame behaviors set their columns on the copy's insert anyway, and a column that must start afresh (a position) goes in `$excludedAttributes`. Related records with their own behavior bring theirs. An invalid copy throws a 422 that says which record failed (`steps.1.name`), and saves nothing; a `EVENT_BEFORE_CLONE` handler can cancel it. There is no clone endpoint: call `cloneActiveRecord()` from a service or an action of your own.

### Errors

Every error response is Yii's own shape, plus the field errors on a 422 ([ADR 011](../docs/adr/011-yii-error-format.md)):

```json
{"name": "Unprocessable entity", "message": "The data is invalid.", "code": 2, "status": 422,
 "errors": {"name": ["Name cannot be blank."]}}
```

`code` is 0 unless it's an `ErrorCode`. Throw an exception; don't build the response. Messages a client sees go through `Yii::t()` and follow `Accept-Language` (`en-US`, `pt-BR`). An unexpected error is a 500 with Yii's generic message; its own message is in the error log, under the request id the `X-Request-ID` header carries.

### Auth

Requests carry an access token, `Authorization: Bearer <jwt>`: HS256 with `JWT_SECRET`, valid 24 hours (`ACCESS_TOKEN_TTL`), claim `sub` (the user id). It is the only token, and nothing about it is stored ([ADR 013](../docs/adr/013-one-jwt-in-local-storage.md)): it can't be revoked, but the user is looked up on every request, so a disabled or deleted user is refused on their next one.

| Endpoint (POST, under `/api/v1/auth`) | What it does |
| --- | --- |
| `register` → 202 | Creates an inactive user and emails a confirmation link (`APP_URL/auth/confirm-email#token=…`; the token is in the fragment, which no server logs) |
| `confirm-email` → 204, `resend-confirmation` → 202 | Activates the user; sends the link again (always 202) |
| `login` → 200 | `{access_token, token_type, expires_in}` |
| `refresh` → 200 | Signed in: a new access token for a still-valid one |
| `forgot-password` → 202, `reset-password` → 204 | Emails a one-hour reset link (always 202); sets the password |
| `change-password` → 204 | Signed in: checks `current_password`, sets the password; the token keeps working |

There is no logout endpoint: a client signs out by forgetting its token.

Users have one or more roles (`app\domain\users\enums\Role`: `admin`, `user`), each a set of permissions (`Permission`: `users:read`, `users:write`); a user has the permissions of all their roles. `GET /api/v1/users/me` returns the profile with `roles` and `permissions`; `PATCH /api/v1/users/me` changes the name. `/api/v1/users` is the admin (users:read, users:write): list with `q`, `status`, `role` (users who have it), `?expand=roles,permissions`; create and update take `name`, `email`, `password`, `status`, `roles` (the whole list).

### API description

There is no OpenAPI description for now ([ADR 010](../docs/adr/010-snake-case-json-and-hand-written-types.md)): an endpoint is its route, its action and its models, and the frontend's types mirror `fields()` and the request models by hand. A generator that reads the PHP types and docblocks is an open item in [`TODO.md`](../TODO.md).

### Logs

The API logs to files in `runtime/logs/`, one a day per kind: `error/`, `warning/` (both with the query string, and neither with client errors: a 4xx or a stale version's 409), `request/` (one line per request, failed ones included), `business/` (access refused, one line each), and `debug/` (warnings logged under the `debug` category), as `<yyyymmdd>_app.log`. In production they are on the `logs` volume (`deploy/compose.prod.yaml`), so they survive a deploy ([ADR 015](../docs/adr/015-log-files.md)). Apart from that query string, no log target records request variables: bodies hold passwords and tokens, and `$_SERVER` and `$_ENV` the secrets.

## Configuration

Settings come from environment variables, read with `env('NAME')` from `src/GlobalFunctions.php`. Every one is required: `env()` throws when a variable isn't set, and the code writes no defaults (`env('APP_NAME')`, `(int) env('ACCESS_TOKEN_TTL')`). `compose.yaml` and `deploy/compose.prod.yaml` pass them all; the database is one `DB_DSN` (`DB_TEST_DSN` for the tests). To run PHP outside Compose, copy `.env.example` to `.env`: the entry points (`public/index.php`, `yii`, `tests/bootstrap.php`) load it, and a variable that is already set always wins over it. The images never contain it, and there are no `*-local.php` files ([ADR 003](../docs/adr/003-configuration-from-environment-variables.md)).

`YII_ENV` (`dev`, `test`, `prod`) and `YII_DEBUG` come from the environment too, defined by the entry points. In `dev`, the debug panel (`/debug`) and Gii (`/gii`) are on, open to any address (the development ports bind to 127.0.0.1).

## Tests

`composer test` applies the migrations to the test database (`DB_TEST_DSN`, `<DB_NAME>_test`) with `tests/bin/yii`, which also applies `tests/Support/Migrations`, syncs the RBAC tables, and runs PHPUnit ([ADR 008](../docs/adr/008-phpunit.md)). `tests/bootstrap.php`, which both load, sets `DB_DSN` to `DB_TEST_DSN`, so the app always reads `DB_DSN` and the tests can't reach the development database. Each test builds the app from `tests/config.php` and runs inside a transaction that is rolled back (`tests/Support/TestCase`).

- `Unit`: classes on their own, with the database (`tests/Unit/*Test.php`, extending `TestCase`).
- `Functional`: HTTP requests through the whole app, in-process (`tests/Functional/*Test.php`, extending `ApiTestCase`). `$this->signInAs(Role::Admin)` or `$this->signInWith('x:read')` signs in as a new user; `$this->get()`, `post()`, `patch()`, `put()` and `delete()` return a `TestResponse` (`assertStatus()`, `assertJsonContains()`, `json()`, `header()`); `sentEmails()` lists what the app sent. An HTTP exception becomes its response; any other exception reaches the test.

The test app (`tests/config.php`) is `config/common.php` and `config/web.php` with a per-test `ArrayCache` and uncached RBAC data, plus the test-only endpoints from `tests/Support/App` and `TestMailer`. Only the tests read it.

## Static analysis

PHPStan runs at level 8 (`phpstan.neon`). Code reads components as `Yii::$app->db`: yii2-extensions/phpstan types them from `tools/phpstan/config.php`, which lists the classes of the components `config/` adds (`jwt`, `requestId`...), the shape of `params`, and the behaviors each model attaches. It reads no environment variable, so it can't reuse `common.php` and `web.php`: add a line there for a new component or behavior. A query class types its behavior's methods with `@method $this` lines instead.

## IDE (PhpStorm)

The checks are `composer check` and `composer test`; set the IDE up so it agrees with them (`.idea/` isn't in the repository):

- **Yii::$app's type:** PhpStorm reads Yii's own types, so it doesn't complete the components `config/` adds (`Yii::$app->jwt`). PHPStan (below) checks them.
- **Code style:** use PHP CS Fixer as the formatter (Settings → PHP → Quality Tools → PHP CS Fixer, with `backend/.php-cs-fixer.dist.php` and the `api` container's interpreter), or the PER Coding Style preset. The default formatter writes `(string)$x` and other things the fixer undoes.
- **PHPStan:** point its inspection at `backend/phpstan.neon`, through the same interpreter, so it matches CI.
- **PHPMD:** point the Mess Detector inspection at `backend/phpmd.xml` as a custom ruleset, through the same interpreter.
- **Inspections that fight the tools:** turn off "Missing @return tag" (Rector and the fixer remove tags that repeat the type) and the missing-`@throws` ones (or set their call-tree depth to 0): nothing removes the tags they add. A getter quick-fix to a magic property is only safe for a public getter on an object that can't be null.
