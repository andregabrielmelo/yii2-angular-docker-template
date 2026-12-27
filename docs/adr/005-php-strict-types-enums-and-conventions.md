# 005. PHP 8.5, strict types, enums, and conventions enforced where a tool can

Status: Accepted (2026-12-26)

## Context

Yii 2 runs on old and new PHP alike, and code written for it often relies on loose typing and on constant maps for enumerations. Beyond the language level, habits split easily (`\is_string()` beside imported classes, `"{$name}"` beside `"$name"`), and common PHP and Yii mistakes (request arrays passed to `findOne()`, `unserialize()`, `rand()`, debug calls) are otherwise caught only by review.

## Decision

- PHP 8.5 (Yii 2.0.55 predates 8.6), every file with `declare(strict_types=1)`, typed properties and return types, `final` classes unless meant to be extended, and native `enum`s for closed sets (roles, permissions, statuses, error codes).
- The conventions live in [`docs/php-conventions.md`](../php-conventions.md), drawn from PHP: The Right Way, the Yii 2.0 guide and Php Inspections (EA Extended). `composer check` enforces every one a tool can:
  - PHP-CS-Fixer (PER-CS, plus `native_function_invocation` without the `\`, `logical_operators`, `no_useless_else`, `random_api_migration` and others), with two rules of the template's own in `backend/tools/CodeStyle/`: `App/no_global_function_imports` and `App/no_unneeded_string_braces`;
  - PHPStan at level 8 with phpstan-strict-rules and phpstan-disallowed-calls (its dangerous, execution, insecure and loose lists, plus `unserialize()`);
  - Rector.

## Consequences

- Code reads components from the app (`Yii::$app->db`), which always has them; `phpstan-bootstrap.php` types `Yii::$app` as `stubs/Application.php`, which lists the app's components with their types.
- `composer cs:fix` writes the imports, unqualifies the functions and drops the braces, so none of it needs remembering.
- A genuinely needed banned call or strict-rule exception is a `@phpstan-ignore <identifier> (reason)` on its line. Review those; never lower the level or add a baseline.
- New PHP versions wait for Yii's support; Dependabot doesn't propose PHP 8.6 yet.
- Rules no tool checks rely on review. Turn one into a check when a tool can do it.
