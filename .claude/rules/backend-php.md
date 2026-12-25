---
paths:
  - "backend/**/*.php"
---

# Backend PHP: conventions and checks

Applies to every PHP file under `backend/`. The full rules, with examples, are in [`docs/php-conventions.md`](../../docs/php-conventions.md) and [`AGENTS.md`](../../AGENTS.md) (§3, §5, §7, §10); this is the checklist. Keep it in step with them: `.claude/rules/backend-php.md` and `.cursor/rules/backend-php.mdc` have the same text.

## Before writing

- Read `docs/php-conventions.md` once per session, and copy the shape of the `users` feature (`domain/users`, `modules/users`) and `backend/core`, not older or outside code.
- Look for what exists before writing it: `backend/core` has errors, auth, permissions, soft delete, locking, auditing, rate limits, search, pagination.
- Check that a Yii method or option exists (`vendor/yiisoft/yii2`, `backend/core`) before using it. Don't guess an API from memory.

## While writing

- `declare(strict_types=1);` first; classes `final` unless meant to be extended; native types on every property, parameter and return; PHPDoc only for what types can't say (generics, array shapes).
- Import classes and write their short name; a clash gets an alias (`use yii\rest\Controller as YiiController;`). Call global functions and constants plainly: `is_string()`, `PHP_EOL`, never `\is_string()` or `use function is_string;`.
- Strings: `"role $name"`, `"$user->id"`; braces only for `{$row['id']}`, `{$a->b->c}`, calls, or a name character right after (`"{$count}th"`).
- `&&`/`||`, `===`, `in_array(..., true)`; guard clauses instead of `else` after `return`/`throw`; `match` for value mapping; conditions are booleans (`$items !== []`, `$x !== null`), no `empty()`.
- Members `private` by default, `readonly` when they don't change; promoted constructor parameters.
- Errors are exceptions: `ApiException`, `ValidationException`, Yii's `HttpException`s, SPL ones; never a bare `Exception`, never `@`. Client-facing text goes through `Yii::t()` with its pt-BR entry.
- Components come from `Instance::ensure()` or the constructor, not `Yii::$app->...` in the middle of a method. `domain/` and `core/` never touch `request`, `response` or the signed-in `user`.

## Yii and the database

- Never pass request data straight to `findOne()`, `findAll()` or `where()`: `findOne((int) $id)` or `['id' => $id]`.
- Conditions in hash or operator format, or a string with bound `params`; never interpolate a value into SQL; no column name from the request without an allowlist (`SearchModel` does it).
- `with()`/`joinWith()` on lists; `exists()` to check for a row; `$db->transaction(...)` around multi-row writes; check what `save()` returns.
- `fields()` never returns hashes, tokens or keys; `rules()` only cover what a client may set.
- Migrations: namespaced, extend `app\core\db\Migration`, `CREATE EXTENSION IF NOT EXISTS` for what they use.

## Security

- Never `unserialize()`, `rand()`, `mt_rand()`, `uniqid()`, `md5()`, `sha1()`, `var_dump()`, `print_r()`, `exec()` and the like (PHPStan rejects them). Use `Json::decode()`, `random_int()`/`random_bytes()`/`OpaqueToken`, Yii's `Security` for passwords, `hash_equals()` for secrets.
- Never log request data, tokens, passwords or email contents.

## Don't game the checks

- Fix the code, not the tools. Never lower the PHPStan level, add a baseline or an `ignoreErrors` entry, turn off a PHP-CS-Fixer or Rector rule, or remove a test to make a check pass.
- A `// @phpstan-ignore <identifier> (reason)` is only for code that is right where the tool is wrong. Give the identifier and the reason, and mention it in your summary.
- Don't hand-edit generated files: run `composer openapi` (and `npm run api:generate`) instead of editing `openapi.json` or `api-types.ts`.

## When done

Run these in the `api` container and report the real output. Never claim a check passed without running it.

```bash
docker compose exec api composer cs:fix   # applies the style rules above
docker compose exec api composer check    # style, PHPStan (strict rules, disallowed calls), Rector, OpenAPI drift
docker compose exec api composer test
```

New behavior comes with a test (`tests/Unit`, `tests/Functional`); a bug fix comes with the test that would have caught it.
