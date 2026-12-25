---
applyTo: "backend/**"
---

# Backend instructions

These extend [`AGENTS.md`](../../AGENTS.md); read it first. [Adding a feature, step by step](../../docs/adding-a-feature.md) shows every file of a complete feature; [`backend/README.md`](../../backend/README.md) describes the core layer.

## A CRUD resource

`ActiveController` gives list, view, create, update and delete with permission checks, pagination, `sort`, `fields`, optimistic locking and soft delete:

```php
/** @extends ActiveController<Project> */
#[OAS\Operation\Get(path: '/api/projects', operationId: 'listProjects', /* ... */)]
// ...one #[OAS\Operation\...] per action, on the class
final class ProjectsController extends ActiveController
{
    #[Override]
    public $modelClass = Project::class;
    #[Override]
    public ?string $searchModelClass = ProjectSearch::class;
    #[Override]
    public ?string $resource = 'projects';   // checks projects:read and projects:write
}
```

- A rule about one record goes in `checkAccess()` (`UsersController` refuses deleting your own account), a filter on every query in `scope()`.
- The route is a `yii\rest\UrlRule` in `config/routes.php` (`'prefix' => 'api', 'pluralize' => false`); the module is registered in `config/web.php`.
- The search model extends `app\core\base\SearchModel`: `modelClass()`, the filters' `rules()`, `applySearch()` (use `unaccentLike()`) and `applyFilters()`. Query-string booleans arrive as `true`/`false` or `1`/`0`.

## Any other endpoint

Extend `app\core\rest\Controller`. Load and check the input with a request model in `requests/` (`$this->validate($model, $data)` throws the 422), call a service in `core/services/`, and return the model or a resource. Actions without a token are listed in `$noAuthActions`; give a public action that sends email or is costly a `RateLimitFilter`. Describe each action with `#[OAS\Operation\Get]`/`#[OAS\Operation\Post]`... on the method (`use OpenApi\Spec as OAS;`).

## Models

- Generate with `./yii gii/model --tableName=<table> --modelClass=<Name> --ns='app\core\models'`, then: strict types, `final`, return types, rules only for client-settable fields, labels through `Yii::t('app', ...)`, and an `#[OAS\Schema]`.
- Hide secrets and `deleted_at` in `fields()`; put relations in `extraFields()` for `?expand=`.
- A model that shouldn't be audited sets `protected static bool $audited = false`.

## Errors

```php
throw new ForbiddenHttpException(Yii::t('app/error', 'You can\'t do this to your own account.'));   // code forbidden
throw new NotFoundHttpException();                    // code not_found
$this->validate($request, $data);                     // 422 with errors by field
```

The `code` is the status in snake case. Only an error a client must tell from another with the same status gets its own: an `ErrorCode` case and an exception implementing `HasErrorCode`, like `EmailNotConfirmedException` (ADR 019).

## Tests

```php
final class ProjectsCest
{
    public function readingOnlyCantChange(FunctionalTester $I): void
    {
        $I->amSignedInWith('projects:read');
        $I->sendPost('/api/projects', ['name' => 'Garden']);

        $I->seeResponseCodeIs(403);
    }
}
```

- `$I->amSignedInAs(Role::Admin)`, `$I->amSignedInWith('x:read')`, `$I->haveUser([...])`, `$I->grabJson()`, `$I->grabTokenFromLastEmail()`.
- One `Cest` per resource in `tests/Functional/`, one `Test` per class in `tests/Unit/`; method names say the behavior (`aStaleUpdateIsAConflict`).
- Test-only models, controllers and tables: `tests/Support/App`, `tests/Support/Migrations`.

## Conventions

Follow [PHP and Yii 2 conventions](../../docs/php-conventions.md): imports instead of qualified names, `"$name"` instead of `"{$name}"`, guard clauses, specific exceptions, no `unserialize`/`rand`/`md5`, request data never straight into `findOne()` or `where()`, eager loading on lists, transactions for multi-row writes. `composer cs:fix` applies the style rules; `composer check` reports the rest that a tool can see.

## Checks

`composer check` (validate, PHP-CS-Fixer, PHPStan level 8, Rector, OpenAPI drift) and `composer test` must pass. `composer cs:fix` and `composer rector:fix` fix what they can.
