# 007. PHP 8.5, strict types, enums, conventions enforced by tools

Status: Accepted (2026-12-26)

## Context

Yii 2 code often relies on loose typing and on constant maps for enumerations. Style habits drift apart. Common mistakes, like passing request arrays to `findOne()` or calling `unserialize()` or `rand()`, are otherwise caught only in review.

## Decision

- PHP 8.5 (Yii 2.0.55 predates 8.6). Every file has `declare(strict_types=1)`, typed properties and returns, and `final` classes unless meant to be extended. Closed sets (roles, permissions, statuses, error codes) are native `enum`s.
- The rules are in [`docs/php-conventions.md`](../php-conventions.md), drawn from PHP: The Right Way, the Yii 2.0 guide and Php Inspections (EA Extended). `composer check` enforces every one a tool can check:
  - PHP-CS-Fixer (PER-CS plus a few rules, two of them our own in `backend/tools/CodeStyle/`);
  - PHPStan level 8 with strict-rules and disallowed-calls;
  - Rector.

## Consequences

- `composer cs:fix` writes imports and formatting, so nobody has to remember them.
- `Yii::$app` is typed by `stubs/Application.php`. A new component gets a `@property-read` line there.
- A banned call that is genuinely needed gets `@phpstan-ignore <identifier> (reason)` on its line. Never lower the level or add a baseline.
- New PHP versions wait for Yii's support, so Dependabot doesn't propose PHP 8.6 yet.
