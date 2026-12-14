# Backend

The Yii2 REST API. It runs in Docker (`compose.yaml` at the repository root): PHP 8.5 FPM in the `api` container, behind `nginx` on <http://localhost:8080>. Every route lives under `/api`.

Run PHP, Composer and `./yii` **inside the `api` container**, so they use its PHP version and extensions:

```bash
docker compose exec api composer install
docker compose exec api composer check          # composer validate + code style + PHPStan + Rector (what CI runs)
docker compose exec api composer test           # migrate the test database, run the Unit and Functional suites
docker compose exec api composer cs:fix         # fix code style (PHP-CS-Fixer, PER-CS)
docker compose exec api composer rector:fix     # apply Rector's changes
docker compose exec api ./yii migrate           # apply migrations (also done when the container starts)
docker compose exec api ./yii migrate/create 'console\migrations\CreatePostTable'
```

## Layout

| Folder | What goes there |
| --- | --- |
| `api/` | The web application: `config/` (`main.php`, `routes.php`), `controllers/`, later `modules/<feature>/`; `web/index.php` is its entry point |
| `common/` | What every application shares: `config/` (`main.php`: db, cache, mailer, log, i18n; `params.php`), `core/` (the generic framework layer, below) |
| `console/` | The console application (`./yii`): `config/`, `migrations/` (namespaced, `console\migrations\M<yymmddhhmmss><Name>`) |
| `tests/` | Codeception: `Unit/`, `Functional/`, and `Support/` (testers, test-only models and endpoints in `App/`, their tables in `Migrations/`) |
| `docker/` | The PHP image (`Dockerfile`, targets `base` and `dev`), PHP and FPM settings, the dev entrypoint, the dev nginx config |

Classes autoload through Composer's PSR-4 map (`api\`, `common\`, `console\`, and `tests\` in development); the `@api`, `@common` and `@console` aliases (`common/config/bootstrap.php`) are for files. `common` never uses anything from `api` or `console`.

## The core layer (`common/core`)

Generic code every feature builds on. Nothing in it knows about a product.

| Folder | What it gives you |
| --- | --- |
| `rest/` | `Controller`: JSON only, bearer-token auth except for `$noAuthActions`, `validate($model, $data)`. `ActiveController`: index/view/create/update/delete for one model, with `<resource>:read`/`:write` permissions, a `scope()` hook, pagination (`page`, `limit` ≤ 100), `sort=-name,id`, and a search model. `Serializer`: lists as `{items, total, _meta}` |
| `base/` | `SearchModel`: `q` (text search, `unaccentLike()` ignores case and accents), `fields`/`expand` checked against the model, filters in `applyFilters()` |
| `db/` | `ActiveRecord`: behaviors chosen by column (below). `ActiveQuery`: `notDeleted()`, `onlyDeleted()`. `Migration`: `timestampColumns()`, `blameColumns()`, `softDeleteColumns()`, `versionColumns()` |
| `behaviors/` | `SoftDeleteBehavior`, `AuditLogBehavior` (to `audit_log`), `BooleanTypecastBehavior` |
| `exceptions/` | `ErrorCode` (the `code` of a problem), `ValidationException` (422), `StaleRecordException` (409) |
| `web/` | `ResponseHandler` (every error as problem details), `RequestLogBehavior` (one log line per request), `CurrentUser` |
| `components/`, `log/` | `RequestId` (`X-Request-ID`), `JsonStreamTarget` (JSON lines on stderr) |
| `helpers/`, `validators/`, `filters/` | `Env`, `ModelLoader` (nested request data → models), `CorsHelper`; `ArrayValidator`; `PermissionFilter` |
| `messages/` | pt-BR translations of the `app` and `app/error` categories (English is the source) |

### Models

Generate a model with Gii (<http://localhost:8080/gii>, "Model Generator"): it already extends `common\core\db\ActiveRecord`. The base class looks at the table's columns:

| Column(s) | Behavior |
| --- | --- |
| `created_at`, `updated_at` (`timestamptz`) | Set on insert and update; serialized as ISO 8601 |
| `created_by`, `updated_by` | The signed-in user's id |
| `deleted_at` | `delete()` sets it instead of deleting; `forceDelete()` deletes; `restore()` through the `softDelete` behavior |
| `version` | Optimistic locking: an update with an old `version` fails, and the API answers 409 |
| (any) | Every insert, update and delete is written to `audit_log`, unless the model sets `protected static bool $audited = false` |

### Errors

Every error response is [RFC 9457](https://www.rfc-editor.org/rfc/rfc9457) problem details (`application/problem+json`):

```json
{"type": "about:blank", "title": "Unprocessable entity", "status": 422, "detail": "The data is invalid.",
 "code": "validation_failed", "requestId": "7f3c…", "errors": {"name": ["Name cannot be blank."]}}
```

Throw an exception; don't build the response. Messages a client sees go through `Yii::t()` and follow `Accept-Language` (`en-US`, `pt-BR`). An unexpected error is a 500 whose message is never sent (it is in the logs, under the same `requestId`).

### Logs

The API logs JSON lines on stderr (`docker compose logs api`): one `request` line per request, and errors and warnings with their exception. No log target records `$_SERVER` or other request variables, because the environment holds the secrets.

## Configuration

Settings come only from environment variables, read with `common\core\helpers\Env` (`string`, `int`, `bool`, `list`). In development `compose.yaml` passes them to the container; a variable without a default is required, and the app refuses to start without it. There are no `*-local.php` files and no `.env` inside `backend/`.

`YII_ENV` (`dev`, `test`, `prod`) and `YII_DEBUG` come from the environment too (`common/config/constants.php`); without them the app runs as production. In `dev`, the debug panel (`/debug`) and Gii (`/gii`) are on.

## Tests

`composer test` sets `YII_ENV=test`, which points the app at the test database (`DB_TEST_NAME`, `<DB_NAME>_test`), applies the migrations there (including `tests/Support/Migrations`), and runs both suites. Each test runs inside a transaction that is rolled back.

- `Unit`: classes on their own, with the database (`tests/Unit/*Test.php`).
- `Functional`: HTTP requests through the whole app, in-process (`tests/Functional/*Cest.php`). `$I->amAuthenticatedAs(TestIdentity::ADMIN_TOKEN)` signs in; `$I->grabJson()` decodes the response.

The test app (`tests/_config/test.php`) is the API plus test-only users, permissions and endpoints from `tests/Support/App`.

## Static analysis

PHPStan runs at level 8 (`phpstan.neon`). `Yii::$app` is typed as nullable, so code that needs a component asks for it with its type, `Instance::ensure('db', Connection::class)`, instead of reading `Yii::$app->db`.
