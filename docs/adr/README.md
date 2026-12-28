# Architecture decision records

Each record is one decision: the situation, what was decided, and what follows from it. They describe the template as it is.

| # | Decision |
| --- | --- |
| [001](001-docker-compose-everywhere.md) | Docker Compose for development and production |
| [002](002-one-yii-application.md) | One Yii application: `core/` for what isn't web code, `modules/v1/` for the endpoints |
| [003](003-services-behind-interfaces.md) | Services are plain classes behind an interface, built by the container |
| [004](004-postgresql.md) | PostgreSQL |
| [005](005-php-strict-types-enums-and-conventions.md) | PHP 8.5, strict types, enums, and conventions enforced where a tool can |
| [006](006-configuration-from-required-environment-variables.md) | Configuration from environment variables, every one required |
| [007](007-one-origin-no-cors.md) | One origin for the app and the API, no CORS |
| [008](008-unversioned-urls-and-the-v1-module.md) | Unversioned URLs; the endpoints in a `v1` module |
| [009](009-snake-case-json-and-hand-written-types.md) | snake_case JSON, hand-written frontend types, no OpenAPI description for now |
| [010](010-problem-details-errors.md) | *Superseded by 017.* Errors as RFC 9457 problem details |
| [011](011-one-jwt-in-local-storage.md) | Authentication: one JWT, refreshable while valid, kept in localStorage |
| [012](012-rbac-roles-in-code.md) | Authorization: roles and permissions in code, Yii's RBAC and AccessControl |
| [013](013-log-files-on-a-volume.md) | Log files only, on a volume in production; the query string and nothing else |
| [014](014-english-and-pt-br.md) | Messages in English and pt-BR |
| [015](015-single-tenant.md) | Single-tenant; tenancy as a later add-on |
| [016](016-rules-for-coding-agents.md) | Rules for coding agents: one source, short path-scoped rules, a fixer hook |
| [017](017-yii-error-format.md) | Errors in Yii's own shape, with the field errors and an integer code |
| [018](018-phpunit.md) | PHPUnit for the backend's tests, with an in-process HTTP client |
| [019](019-apcu-cache.md) | APCu for the cache |
| [020](020-opt-in-soft-delete-scopes.md) | *Superseded by 022.* Soft-deleted rows are left out where asked, not by `find()` |
| [021](021-no-soft-delete-and-independent-behaviors.md) | Each behavior works on its own (its "no soft delete" superseded by 022) |
| [022](022-standalone-soft-delete.md) | Soft delete as a standalone, opt-in behavior |

The records were consolidated on 2026-12-26: each states only what holds today, and the alternatives that were tried are in its Context. The 28 records before that, with their superseded decisions, are in the git history before that change.

A new decision gets a record that copies this shape (Status, Context, Decision, Consequences), takes the next number, and is added to this table. A decision that changes gets a new record that supersedes the old one; the old one stays, marked *Superseded by NNN*, so the reasoning isn't lost.
