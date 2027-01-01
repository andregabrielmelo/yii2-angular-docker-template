# 007. PHP 8.5, strict types, enums, conventions enforced by tools

Status: Accepted (2026-12-26)

## Context

Yii 2 code often relies on loose typing and on constant maps for enumerations. Style habits drift apart. Common mistakes, like passing request arrays to `findOne()` or calling `unserialize()` or `rand()`, are otherwise caught only in review.

The first set of tools was PHP-CS-Fixer, PHPStan and Rector. PHP Mess Detector, two PHPStan extensions and three Composer checks joined them later, chosen from [jakzal/phpqa's list](https://github.com/jakzal/phpqa#available-tools). Tools that repeat a check we already have were left out: deptrac and phparkitect (PHPStan's `disallowedNamespaces` checks the layers), Psalm and Phan (PHPStan), PHP_CodeSniffer (PHP-CS-Fixer, and PHPMD for PSR-1's naming rules), phpcpd (abandoned). So were mutation testing (Infection: slow, and most suites need the database) and the reports that gate nothing (phpmetrics, phpinsights, churn).

## Decision

- PHP 8.5 (Yii 2.0.55 predates 8.6). Every file has `declare(strict_types=1)`, typed properties and returns, and `final` classes unless meant to be extended. Closed sets (roles, permissions, statuses, error codes) are native `enum`s.
- The code follows the PHP-FIG standards PSR-1, PSR-4 and PER Coding Style (which replaces PSR-12), as PHP: The Right Way's Code Style Guide recommends; the conventions' section S says which tool enforces each rule.
- The rules are in [`docs/php-conventions.md`](../php-conventions.md), drawn from PHP: The Right Way, the Yii 2.0 guide, Php Inspections (EA Extended) and Clean Code PHP. `composer check` enforces every one a tool can check:
  - PHP-CS-Fixer (`@PER-CS` and `@PER-CS:risky`, `@PHP8x5Migration`, plus a few rules, one of them our own in `backend/tools/CodeStyle/`);
  - PHPStan level 8 with strict-rules, disallowed-calls, phpstan-phpunit (PHPUnit's assertions and mocks), phpstan-deprecation-rules (calls to anything `@deprecated`, before an update removes it) and yii2-extensions/phpstan (`Yii::$app`'s components, `params`, behaviors' members, Active Record rows);
  - PHP Mess Detector (`phpmd.xml`): complexity, size, naming, unused code and design, minus the rules that fight how Yii is written;
  - Rector;
  - PSR-4: `composer dump-autoload --optimize --strict-psr --dry-run` (`composer psr4`) fails on a class whose namespace or file name doesn't match its folder;
  - for `composer.json`: ergebnis/composer-normalize (one order and format), composer-require-checker (every symbol the app uses comes from a package or extension it requires) and composer-unused (every package it requires is used).

## Consequences

- `composer cs:fix` writes imports and formatting, so nobody has to remember them.
- `Yii::$app` is typed by yii2-extensions/phpstan from `tools/phpstan/config.php`, which lists the components' classes, `params` and the behaviors each model attaches. It describes types and reads no environment variable, so it can't reuse `config/common.php` and `config/web.php` (their `env()` calls throw when a variable isn't set): a new component or behavior gets a line there too. A query class keeps its `@method $this` lines for its behavior's methods, and stays out of that list, where the behavior's own return type would replace them.
- A banned call that is genuinely needed gets `@phpstan-ignore <identifier> (reason)` on its line. A PHPMD finding that is by design gets `@SuppressWarnings("PHPMD.<Rule>")` in the doc comment, with the reason. Never lower the level, add a baseline, or turn a rule off to get green; a rule that fights Yii itself is excluded in `phpmd.xml` with the reason.
- The dev image has `bcmath`, which composer-require-checker needs. A file outside Composer's autoload that the app runs (`config/`, `public/index.php`, `bin/yii`) is listed in `composer-require-checker.json` and `composer-unused.php`, so its packages count.
- New PHP versions wait for Yii's support, so Dependabot doesn't propose PHP 8.6 yet.
