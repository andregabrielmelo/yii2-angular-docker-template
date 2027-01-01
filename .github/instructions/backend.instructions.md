---
applyTo: "backend/**"
---

# Backend instructions

These extend [`AGENTS.md`](../../AGENTS.md); read it first. [Adding a feature, step by step](../../docs/adding-a-feature.md) shows every file of a complete feature; [`backend/README.md`](../../backend/README.md) describes the core layer.

## A CRUD resource

`ActiveController` gives list, view, create, update and delete with permission checks, pagination, `sort`, `fields` and optimistic locking:

```php
/** @extends ActiveController<Project> */
final class ProjectsController extends ActiveController
{
    #[Override]
    public string $modelClass = Project::class;
    #[Override]
    public ?string $searchModelClass = ProjectSearch::class;
    #[Override]
    public ?BackedEnum $resource = Resource::Projects;   // checks projects:read and projects:write
}
```

- Permissions are checked by Yii's `AccessControl` (`ActiveController` builds it from `$resource`; other controllers configure it with `'permissions' => [...]`). A rule about one record goes in `checkAccess()` (`UsersController` refuses deleting your own account), a filter on every query in `scope()`.
- The controller lives in `modules/v1/<feature>/controllers/` and is listed in `v1\Module::$controllerMap` (`'projects' => ProjectsController::class`). The route is a `yii\rest\UrlRule` in `config/routes.php` (`'prefix' => 'api/v1', 'pluralize' => false, 'controller' => ['projects' => 'v1/projects']`).
- The search model extends `app\core\base\SearchModel`: the filters' attributes and `rules()` (after `...parent::rules()`), and `query()`, which builds the list's query (columns qualified by the model's static `tableName()`), matches `q` with `textMatches(...$columns)` (case and accents ignored) and eager-loads the relations clients expand. `fields` and `expand` only shape the JSON. Query-string booleans arrive as `true`/`false` or `1`/`0`.

## Any other endpoint

Extend `app\core\rest\Controller`. Load and check the input with a request model in `requests/` (`$this->validate($model, $data)` throws the 422), call a service in `domain/<feature>/services/`, and return the model. Actions without a token are listed in `$noAuthActions`. Yii's `RateLimiter` limits signed-in users (`User::getRateLimit()`); per-IP limits on public endpoints are nginx's (`limit_req` on `/api/v1/auth/` in `frontend/docker/nginx/default.conf.template`).

## Models

- Generate with `bin/yii gii/model --tableName=<table> --modelClass=<Name> --ns='app\domain\<feature>\models' --queryNs='app\domain\<feature>\queries'`, then: strict types, `final`, return types, rules only for client-settable fields, and labels through `Yii::t('app', ...)`.
- List what clients see in `fields()` (the template does; dates through `DateHelper::datetimeToIso8601()`), never secrets; put relations in `extraFields()` for `?expand=`. A `version` column needs `optimisticLock()` returning `'version'`.
- A model that shouldn't be audited does `unset($behaviors[AuditLogBehavior::NAME])` after `...parent::behaviors()`.
- `find()` and `delete()` are Yii's. A model that keeps its deleted rows attaches `SoftDeleteBehavior`, overrides `delete()` to call `softDelete()`, and gives its query class `SoftDeleteQueryBehavior` (`notDeleted()`, `deleted()`); a query you write on it calls `notDeleted()` itself (ADR 018). A behavior never references another behavior: each works on any Yii ActiveRecord.
- Every model gets timestamp, blameable and audit: unset in `behaviors()` the ones the table has no columns for (Gii writes it).

## Errors

```php
throw new ForbiddenHttpException(Yii::t('app/error', 'You can\'t do this to your own account.'));   // 403, code 0
throw new NotFoundHttpException(Yii::t('app/error', 'This item doesn\'t exist.'));               // 404, code 0
$this->validate($request, $data);                     // 422 with errors by field
```

The body is Yii's `{name, message, code, status}`, plus `errors` on a 422 (ADR 011). `code` is 0 unless a client must tell the error from another with the same status: then it gets an `ErrorCode` case, passed as the exception's code by an exception like `EmailNotConfirmedException`. An unexpected exception is a 500 with Yii's generic message; its detail goes to the log.

## Tests

```php
final class ProjectsTest extends ApiTestCase
{
    public function testReadingOnlyCantChange(): void
    {
        $this->signInWith('projects:read');

        $this->post('/api/v1/projects', ['name' => 'Garden'])->assertStatus(403);
    }
}
```

- PHPUnit (ADR 008). `tests/Functional/` extends `ApiTestCase`: `$this->signInAs(Role::Admin)`, `$this->signInWith('x:read')`, `$this->haveUser([...])`, `$this->get()`/`post()`/`patch()`/`delete()` returning a `TestResponse` (`assertStatus()`, `assertJsonContains()`, `json()`, `header()`), `$this->sentEmails()`, `$this->tokenFromLastEmail()`. `tests/Unit/` extends `TestCase`. Both run in a rolled-back transaction.
- One test class per resource in `tests/Functional/`, one per class in `tests/Unit/`; method names say the behavior (`testAStaleUpdateIsAConflict`).
- Test-only models, controllers and tables: `tests/Support/App`, `tests/Support/Migrations`.

## Conventions

Follow [PHP and Yii 2 conventions](../../docs/php-conventions.md): the standards (S: PSR-1, PSR-4, PER-CS, English names) and clean code (D) as well as the PHP and Yii rules. `composer cs:fix` applies its style rules, and `composer check` reports what a tool can see. The rules no tool checks (query safety, transactions, `fields()`, exceptions) are in [`.claude/rules/backend-php.md`](../../.claude/rules/backend-php.md), which is shared with Claude Code.

## Checks

`composer check` (validate, normalize, PSR-4, PHP-CS-Fixer, PHPStan level 8, PHPMD, Rector, composer-require-checker, composer-unused) and `composer test` must pass. `composer cs:fix` and `composer rector:fix` fix what they can.
