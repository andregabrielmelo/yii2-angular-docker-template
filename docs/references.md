# Stack and references

What the template is built on, the version it pins, and where the official documentation is. Read these instead of answering from memory: the code here follows them, and the installed code (`backend/vendor/`, `frontend/node_modules/`) is the final word on what a version can do. The versions come from `backend/composer.json`, `frontend/package.json`, the Dockerfiles and the Compose files; Dependabot keeps them current.

## Backend

| Part | Version | Documentation |
| --- | --- | --- |
| PHP | 8.5 (`php:8.5-fpm-alpine`) | [PHP manual](https://www.php.net/manual/en/), [supported versions](https://www.php.net/supported-versions.php) |
| Yii 2 | 2.0.56 | [The Definitive Guide to Yii 2.0](https://www.yiiframework.com/doc/guide/2.0/en), [API reference](https://www.yiiframework.com/doc/api/2.0), [REST guide](https://www.yiiframework.com/doc/guide/2.0/en/rest-quick-start), [Active Record](https://www.yiiframework.com/doc/guide/2.0/en/db-active-record), [behaviors](https://www.yiiframework.com/doc/guide/2.0/en/concept-behaviors), [RBAC](https://www.yiiframework.com/doc/guide/2.0/en/security-authorization#rbac) |
| yii2-symfonymailer | 5 | [README](https://github.com/yiisoft/yii2-symfonymailer), [Symfony Mailer](https://symfony.com/doc/current/mailer.html) |
| yii2-gii, yii2-debug | 2.2, 2.1 (development only) | [Gii guide](https://www.yiiframework.com/extension/yiisoft/yii2-gii/doc/guide/2.2/en), [debug guide](https://www.yiiframework.com/extension/yiisoft/yii2-debug/doc/guide/2.0/en) |
| lcobucci/jwt | 5 | [Documentation](https://lcobucci-jwt.readthedocs.io/en/stable/) |
| vlucas/phpdotenv | 5 | [README](https://github.com/vlucas/phpdotenv) |
| Composer | 2 | [Documentation](https://getcomposer.org/doc/) |
| Codeception | 5 (Yii2 module 2) | [Documentation](https://codeception.com/docs/Introduction), [Yii2 module](https://codeception.com/docs/modules/Yii2) |
| PHPUnit | (what Codeception runs on) | [Documentation](https://docs.phpunit.de/) |
| PHPStan | 2 (level 8, strict rules) | [Documentation](https://phpstan.org/user-guide/getting-started), [PHPDoc types](https://phpstan.org/writing-php-code/phpdoc-types), [error identifiers](https://phpstan.org/error-identifiers) |
| PHP-CS-Fixer | 3 | [Documentation](https://cs.symfony.com/), [rules](https://cs.symfony.com/doc/rules/index.html) |
| Rector | 2 | [Documentation](https://getrector.com/documentation) |

## PHP conventions

| Reference | What it's for here |
| --- | --- |
| [PER Coding Style](https://www.php-fig.org/per/coding-style/) | The code style PHP-CS-Fixer applies |
| [PHP-FIG PSRs](https://www.php-fig.org/psr/) | Autoloading (PSR-4), logging and container interfaces |
| [PHP The Right Way](https://phptherightway.com/) | General good practice |
| [RFC 9457: Problem Details for HTTP APIs](https://www.rfc-editor.org/rfc/rfc9457) | The API's error format ([ADR 010](adr/010-problem-details-errors.md)) |
| [PHP and Yii 2 conventions](php-conventions.md) | This repository's own rules, built on the above |

## Database

| Part | Version | Documentation |
| --- | --- | --- |
| PostgreSQL | 18 (`postgres:18-alpine`) | [Documentation](https://www.postgresql.org/docs/18/), [SQL commands](https://www.postgresql.org/docs/18/sql-commands.html), [`unaccent`](https://www.postgresql.org/docs/18/unaccent.html) |

## Frontend

| Part | Version | Documentation |
| --- | --- | --- |
| Angular | 22 | [Documentation](https://angular.dev/overview), [signals](https://angular.dev/guide/signals), [Signal Forms](https://angular.dev/guide/forms/signals/overview), [style guide](https://angular.dev/style-guide), [testing](https://angular.dev/guide/testing) |
| TypeScript | 6 | [Handbook](https://www.typescriptlang.org/docs/handbook/intro.html) |
| RxJS | 7.8 | [Documentation](https://rxjs.dev/guide/overview) |
| Spartan | 1.11 | [Components](https://www.spartan.ng/components) |
| Tailwind CSS | 4 | [Documentation](https://tailwindcss.com/docs) |
| TanStack Table | 9 | [Angular Table](https://tanstack.com/table/latest/docs/framework/angular) |
| ng-icons (Lucide) | 36 | [ng-icons](https://ng-icons.github.io/ng-icons/), [Lucide icons](https://lucide.dev/icons/) |
| Vitest | 5 | [Documentation](https://vitest.dev/guide/) |
| ESLint, typescript-eslint, angular-eslint | 10, 8, 22 | [ESLint](https://eslint.org/docs/latest/), [typescript-eslint](https://typescript-eslint.io/getting-started/), [angular-eslint](https://github.com/angular-eslint/angular-eslint) |
| Prettier | 3 | [Documentation](https://prettier.io/docs/) |
| Node.js | 24 (`node:24-alpine`) | [Documentation](https://nodejs.org/docs/latest-v24.x/api/) |

## Infrastructure

| Part | Version | Documentation |
| --- | --- | --- |
| Docker Compose | (Compose Specification) | [Compose file reference](https://docs.docker.com/reference/compose-file/), [Dockerfile reference](https://docs.docker.com/reference/dockerfile/) |
| nginx | 1.31 (`nginx:1.31-alpine`) | [Documentation](https://nginx.org/en/docs/) |
| Mailpit | 1.35 (development only) | [Documentation](https://mailpit.axllent.org/docs/) |
| GitHub Actions | | [Documentation](https://docs.github.com/en/actions), [security hardening](https://docs.github.com/en/actions/security-for-github-actions/security-guides/security-hardening-for-github-actions) |
| Dependabot | | [Configuration options](https://docs.github.com/en/code-security/dependabot/working-with-dependabot/dependabot-options-reference) |
| CodeQL, gitleaks | | [CodeQL](https://codeql.github.com/docs/), [gitleaks](https://github.com/gitleaks/gitleaks) |

## Practices

| Reference | Where it applies |
| --- | --- |
| [Gitflow](https://www.atlassian.com/git/tutorials/comparing-workflows/gitflow-workflow) | Branches ([CLAUDE.md](../CLAUDE.md#git-workflow)) |
| [Conventional Commits 1.0.0](https://www.conventionalcommits.org/en/v1.0.0/) | Commit messages, checked in CI |
| [Semantic Versioning](https://semver.org/) | Releases ([CHANGELOG.md](../CHANGELOG.md)) |
| [Architecture decision records](https://adr.github.io/) | [`docs/adr/`](adr/README.md) |
