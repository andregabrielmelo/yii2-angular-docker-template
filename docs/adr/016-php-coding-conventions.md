# 016. PHP coding conventions, enforced where a tool can

Status: Accepted (2026-12-25)

## Context

[ADR 006](006-php-strict-types-and-enums.md) set the language level and the tools (PER-CS, PHPStan level 8, Rector), but not how the code reads beyond them. Two habits were split: classes were imported while built-in functions were written `\is_string()` (PHP-CS-Fixer's `native_function_invocation`), and interpolated strings used `{$name}` where `$name` says the same. Common PHP and Yii mistakes (request arrays passed to `findOne()`, `unserialize()`, `rand()`, debug calls) were caught only by review.

## Decision

The conventions live in [`docs/php-conventions.md`](../php-conventions.md), drawn from PHP: The Right Way, the Yii 2.0 guide and Php Inspections (EA Extended), and `composer check` enforces every one a tool can:

- **Imports over qualifiers.** Classes, functions and constants are imported (`use function is_string;`), never written with a leading `\` or a namespace path. A clashing short name gets an alias (`YiiController`, `WebUser`). The one namespace alias left is `OpenApi\Spec as OAS`, whose attribute names clash with Yii's. `use function` compiles to the same opcodes as `\is_string()`, so nothing is slower.
- **No unneeded braces in strings.** `"$name"` and `"$user->id"`, with braces only for array access, chains, calls, or a name character right after. PHP-CS-Fixer has no rule for this (its `explicit_string_variable` does the opposite), so the template has its own, `App/no_unneeded_string_braces`, in `backend/tools/CodeStyle/`, with a unit test.
- **More PHP-CS-Fixer rules:** `logical_operators`, `no_useless_else`, `no_superfluous_elseif`, `no_useless_return`, `simplified_if_return`, `combine_consecutive_issets`/`_unsets`, `modernize_strpos`, `no_alias_functions`, and `random_api_migration` to `random_int`.
- **phpstan-strict-rules**, without `dynamicCallOnStaticMethod` (Codeception's `$this->assertSame()`), `disallowedShortTernary` (`glob(...) ?: []`), and the "maybe" checks on method signatures and property PHPDoc (Yii's own are `array` and `mixed`).
- **phpstan-disallowed-calls**, with its dangerous, execution, insecure and loose lists, plus `unserialize()`.

## Consequences

- `composer cs:fix` writes the imports and drops the braces, so neither needs remembering.
- A genuinely needed banned call or strict-rule exception is a `@phpstan-ignore <identifier> (reason)` on its line, or an `ignoreErrors` entry with a path (`putenv()` in `GlobalFunctionsTest`). Review those.
- Two more dev packages for Dependabot to keep current. The production image doesn't have them, nor `backend/tools/`.
- Rules no tool checks (C1 to C14, the rest of B) rely on review. Turn one into a check when a tool can do it.
