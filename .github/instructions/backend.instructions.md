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

Extend `app\core\rest\Controller`. Load and check the input with a request model in `requests/` (`$this->validate($model, $data)` throws the 422), call a service in `domain/<feature>/`, and return the model or a resource. Actions without a token are listed in `$noAuthActions`; give a public action that sends email or is costly a `RateLimitFilter`. Describe each action with `#[OAS\Operation\Get]`/`#[OAS\Operation\Post]`... on the method (`use OpenApi\Spec as OAS;`).

## Models

- Generate with `./yii gii/model --tableName=<table> --modelClass=<Name> --ns='app\domain\<feature>'`, then: strict types, `final`, return types, rules only for client-settable fields, labels through `Yii::t('app', ...)`, and an `#[OAS\Schema]`.
- Hide secrets and `deleted_at` in `fields()`; put relations in `extraFields()` for `?expand=`.
- A model that shouldn't be audited sets `protected static bool $audited = false`.

## Errors

```php
throw new ApiException(403, AuthError::OwnAccount);   // an enum implementing ProblemCode
throw new NotFoundHttpException();                    // code not_found
$this->validate($request, $data);                     // 422 with errors by field
```

A `ProblemCode` enum gives the `code` and the default message (through `Yii::t('app/error', ...)`).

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

The checklist from [PHP and Yii 2 conventions](../../docs/php-conventions.md), the same as `.claude/rules/backend-php.md` and `.cursor/rules/backend-php.mdc`. `composer cs:fix` applies the style rules; `composer check` reports the rest that a tool can see.

### Before writing

- Read `docs/php-conventions.md` once per session, and copy the shape of the `users` feature (`domain/users`, `modules/users`) and `backend/core`, not older or outside code.
- Look for what exists before writing it: `backend/core` has errors, auth, permissions, soft delete, locking, auditing, rate limits, search, pagination.
- Check that a Yii method or option exists (`vendor/yiisoft/yii2`, `backend/core`) before using it. Don't guess an API from memory.

### While writing

- `declare(strict_types=1);` first; classes `final` unless meant to be extended; native types on every property, parameter and return; PHPDoc only for what types can't say (generics, array shapes).
- Import classes and write their short name; a clash gets an alias (`use yii\rest\Controller as YiiController;`). Call global functions and constants plainly: `is_string()`, `PHP_EOL`, never `\is_string()` or `use function is_string;`.
- Strings: `"role $name"`, `"$user->id"`; braces only for `{$row['id']}`, `{$a->b->c}`, calls, or a name character right after (`"{$count}th"`).
- `&&`/`||`, `===`, `in_array(..., true)`; guard clauses instead of `else` after `return`/`throw`; `match` for value mapping; conditions are booleans (`$items !== []`, `$x !== null`), no `empty()`.
- Members `private` by default, `readonly` when they don't change; promoted constructor parameters.
- Errors are exceptions: `ApiException`, `ValidationException`, Yii's `HttpException`s, SPL ones; never a bare `Exception`, never `@`. Client-facing text goes through `Yii::t()` with its pt-BR entry.
- Components come from `Instance::ensure()` or the constructor, not `Yii::$app->...` in the middle of a method. `domain/` and `core/` never touch `request`, `response` or the signed-in `user`.

### Yii and the database

- Never pass request data straight to `findOne()`, `findAll()` or `where()`: `findOne((int) $id)` or `['id' => $id]`.
- Conditions in hash or operator format, or a string with bound `params`; never interpolate a value into SQL; no column name from the request without an allowlist (`SearchModel` does it).
- `with()`/`joinWith()` on lists; `exists()` to check for a row; `$db->transaction(...)` around multi-row writes; check what `save()` returns.
- `fields()` never returns hashes, tokens or keys; `rules()` only cover what a client may set.
- Migrations: namespaced, extend `app\core\db\Migration`, `CREATE EXTENSION IF NOT EXISTS` for what they use.

### Security

- Never `unserialize()`, `rand()`, `mt_rand()`, `uniqid()`, `md5()`, `sha1()`, `var_dump()`, `print_r()`, `exec()` and the like (PHPStan rejects them). Use `Json::decode()`, `random_int()`/`random_bytes()`/`OpaqueToken`, Yii's `Security` for passwords, `hash_equals()` for secrets.
- Never log request data, tokens, passwords or email contents.

### Don't game the checks

- Fix the code, not the tools. Never lower the PHPStan level, add a baseline or an `ignoreErrors` entry, turn off a PHP-CS-Fixer or Rector rule, or remove a test to make a check pass.
- A `// @phpstan-ignore <identifier> (reason)` is only for code that is right where the tool is wrong. Give the identifier and the reason, and mention it in your summary.
- Don't hand-edit generated files: run `composer openapi` (and `npm run api:generate`) instead of editing `openapi.json` or `api-types.ts`.

## Checks

`composer check` (validate, PHP-CS-Fixer, PHPStan level 8, Rector, OpenAPI drift) and `composer test` must pass. `composer cs:fix` and `composer rector:fix` fix what they can.
