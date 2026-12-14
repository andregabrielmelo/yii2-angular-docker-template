# 006. PHP 8.5, strict types and native enums

Status: Accepted (2026-12-14)

## Context

Yii 2 runs on old and new PHP alike, and code written for it often relies on loose typing and on constant maps for enumerations (seonsfenix's `BaseType`).

## Decision

PHP 8.5 (Yii 2.0.55 predates 8.6), every file with `declare(strict_types=1)`, typed properties and return types, native `enum`s for closed sets (roles, permissions, statuses, error codes), and PHPStan at level 8 with PHP-CS-Fixer (PER-CS) and Rector in `composer check`.

## Consequences

- PHPStan types `Yii::$app` as nullable, so code asks for components with their type (`Instance::ensure('db', Connection::class)`).
- New PHP versions wait for Yii's support; Dependabot doesn't propose PHP 8.6 yet.
