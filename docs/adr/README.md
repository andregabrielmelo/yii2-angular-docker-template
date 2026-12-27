# Architecture decision records

Each record is one decision: the situation, what was decided, and what follows from it. A decision that changes gets a new record that supersedes the old one; the old one stays, marked *Superseded*, so the reasoning isn't lost.

| # | Decision | Status |
| --- | --- | --- |
| [001](001-jwt-access-and-refresh-tokens.md) | JWT access tokens in memory, rotating refresh tokens in a cookie | Accepted; the refresh token, revocation and memory-only storage superseded by 027 |
| [002](002-one-origin-no-cors.md) | One origin for the app and the API, no CORS | Accepted |
| [003](003-problem-details-errors.md) | Errors as RFC 9457 problem details, validation as 422 | Accepted; codes narrowed by 019 |
| [004](004-postgresql.md) | PostgreSQL | Accepted |
| [005](005-snake-case-json.md) | snake_case JSON on both sides | Accepted |
| [006](006-php-strict-types-and-enums.md) | PHP 8.5, strict types and native enums | Accepted |
| [007](007-no-api-versioning-yet.md) | No API versioning until it's needed | Accepted |
| [008](008-single-tenant.md) | Single-tenant; tenancy as a later add-on | Accepted |
| [009](009-english-and-pt-br.md) | Messages in English and pt-BR | Accepted |
| [010](010-configuration-from-the-environment.md) | Configuration only from environment variables | Superseded in part by 014 |
| [011](011-committed-openapi-and-generated-types.md) | A committed OpenAPI description and generated frontend types | Superseded by 025 |
| [012](012-docker-compose-everywhere.md) | Docker Compose for development and production | Accepted |
| [013](013-one-yii-application.md) | One Yii application, with a web and a console entry point | Accepted; `domain/` superseded by 018 |
| [014](014-env-function-and-dotenv.md) | Settings read with `env()`, and an optional `backend/.env` | Superseded in part by 020 |
| [015](015-log-files-beside-stderr.md) | Log files beside stderr, with the query string on errors | Superseded in part by 021 |
| [016](016-php-coding-conventions.md) | PHP coding conventions, enforced where a tool can | Accepted |
| [017](017-rules-for-coding-agents.md) | Rules for coding agents: one source, short path-scoped rules, a fixer hook | Accepted |
| [017](017-rbac-roles-in-code-assignments-in-the-database.md) | RBAC with roles and permissions in code, assignments in the database | Accepted; one role per user superseded by 024, the wrapper and checkAccess() by 026 |
| [018](018-models-enums-and-services-in-core.md) | Models, enums and services in `core/` | Accepted |
| [019](019-yii-http-exceptions-and-status-codes.md) | Yii's HTTP exceptions, with a code from the status | Accepted |
| [020](020-required-environment-variables.md) | Every environment variable is required, and the entry points load `backend/.env` | Accepted |
| [021](021-log-files-on-a-volume.md) | Log files only, on a volume in production | Accepted |
| [022](022-api-reference-in-production.md) | The API reference in production too | Superseded by 025 |
| [023](023-lcobucci-jwt-component-and-auth-method.md) | A `Jwt` component and `JwtHttpBearerAuth` over lcobucci/jwt | Accepted |
| [024](024-several-roles-per-user.md) | A user can have several roles | Accepted; the wrapper superseded by 026 |
| [025](025-no-openapi-description-for-now.md) | No OpenAPI description for now; hand-written frontend types | Accepted |
| [026](026-yii-rbac-and-access-control-directly.md) | Yii's RBAC and AccessControl directly | Accepted |
| [027](027-one-jwt-in-local-storage.md) | One JWT, no refresh tokens, kept in localStorage | Accepted |
| [028](028-services-behind-interfaces-in-the-container.md) | Services are plain classes behind an interface, built by the container | Accepted |

A new record copies the shape of these (Status, Context, Decision, Consequences), takes the next number, and is added to this table.
