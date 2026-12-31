# Architecture decision records

Each record is one decision that holds today: the situation, what was decided, and what follows from it. Alternatives that were tried appear in its Context.

## Platform

| # | Decision |
| --- | --- |
| [001](001-docker-compose.md) | Docker Compose for development and production |
| [002](002-postgresql.md) | PostgreSQL |
| [003](003-configuration-from-environment-variables.md) | Configuration from environment variables, every one required |
| [004](004-one-origin-no-cors.md) | One origin for the app and the API, no CORS |

## Backend structure

| # | Decision |
| --- | --- |
| [005](005-backend-layout.md) | One Yii application in the pds/skeleton layout: `src/` holds `core/`, `domain/<feature>/`, `modules/v1/` |
| [006](006-services-behind-interfaces.md) | Services are plain classes behind an interface, built by the container |
| [007](007-php-conventions.md) | PHP 8.5, strict types, enums, conventions enforced by tools |
| [008](008-phpunit.md) | PHPUnit, with an in-process HTTP client |

## API

| # | Decision |
| --- | --- |
| [009](009-versioned-urls.md) | Versioned URLs: the endpoints under `/api/v1` |
| [010](010-snake-case-json-and-hand-written-types.md) | snake_case JSON and hand-written frontend types |
| [011](011-yii-error-format.md) | Errors in Yii's own shape, plus field errors and an integer code |
| [012](012-english-and-pt-br.md) | Messages in English and pt-BR |

## Security and operations

| # | Decision |
| --- | --- |
| [013](013-one-jwt-in-local-storage.md) | Authentication: one JWT, refreshable while valid, kept in localStorage |
| [014](014-rbac-roles-in-code.md) | Authorization: roles and permissions in code, Yii's RBAC and AccessControl |
| [015](015-log-files.md) | Log files on a volume; only the query string is recorded |
| [016](016-apcu-cache.md) | APCu for the cache |

## Data

| # | Decision |
| --- | --- |
| [017](017-single-tenant.md) | Single-tenant; tenancy as a later add-on |
| [018](018-behaviors-and-soft-delete.md) | Each behavior works on its own; soft delete is opt-in |

## Process

| # | Decision |
| --- | --- |
| [019](019-rules-for-coding-agents.md) | Rules for coding agents: one source, short path-scoped rules, a fixer hook |
| [020](020-opt-in-pre-commit-hook.md) | An opt-in Git pre-commit hook for the PHP code style |

## Writing a record

A new decision copies this shape (Status, Context, Decision, Consequences), takes the next number, and joins the table for its section. When a decision changes, edit its record so it keeps describing what holds, and say in Context what it replaced. Git keeps the old text.

## Old numbers

On 2026-12-31 the records were condensed: superseded records were folded into the ones that replaced them, and the set was renumbered and grouped by topic. Commit messages, the changelog and projects started from earlier versions use the old numbers:

| Old | New | | Old | New | | Old | New |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 001 | 001 | | 008 | 009 | | 015 | 017 |
| 002 | 005 | | 009 | 010 | | 016 | 019 |
| 003 | 006 | | 010 | 011 | | 017 | 011 |
| 004 | 002 | | 011 | 013 | | 018 | 008 |
| 005 | 007 | | 012 | 014 | | 019 | 016 |
| 006 | 003 | | 013 | 015 | | 020 | 018 |
| 007 | 004 | | 014 | 012 | | 021 | 018 |
