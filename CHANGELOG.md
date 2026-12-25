# Changelog

Releases follow [Semantic Versioning](https://semver.org/); each is a `release/<version>` (or, for a fix, `hotfix/<version>`) branch merged into `main` and tagged `v<version>`.

## Unreleased

- **Breaking: a user's role is the `user.role` column** ([ADR 014](docs/adr/014-roles-as-rbac-default-roles.md)). Roles are RBAC default roles that `RoleRule` grants by that column, and `authManager` is `app\core\rbac\DefaultRoleManager`, a `DbManager` without assignments. Migration `M261224100000AddUserRole` copies each user's role from `auth_assignment` and drops the table; `./yii rbac/sync` then attaches the rule to the roles (both run on start and deploy). `Rbac::assignRole()` is gone: set `$user->role` instead. The API is unchanged.

## 0.2.0 (2026-12-24)

- **Breaking: the backend is one Yii application** ([ADR 013](docs/adr/013-one-yii-application.md)). `api/`, `common/` and `console/` are gone. In their place are `config/` (`common.php`, `web.php`, `console.php`), `controllers/`, `modules/`, `domain/`, `core/` (now with `openapi/`), `commands/`, `migrations/` (templates in `migrations/templates/`), `mail/`, `web/` and one `runtime/`. Every class moved to the `app\` namespace. To keep an existing database, rename its migration history once:

  ```sql
  UPDATE migration SET version = replace(version, 'console\migrations\', 'app\migrations\') WHERE version LIKE 'console%';
  ```

- **`CloneableBehavior`**: copies a record and the records it owns (nested, in order) in one transaction; an invalid copy is a 422 and saves nothing. `ActiveController::$cloneable` adds `POST /<resource>/{id}/clone`.
- **`PositionBehavior`**: a 1..n order per group, kept on insert, move, group change, delete, soft delete and restore, with an advisory lock per group; `Migration::positionColumn()` and `addPositionConstraint()` (unique, deferred to commit).
- **Soft-deleted rows on request:** `ActiveQuery::filterDeleted()`, and `deleted=only|with` on a search model that sets `$deletedFilter`.
- Soft delete and restore run in a transaction, events included; a record with a `TransactionalBehavior` runs every save and delete in one.
- PHP-CS-Fixer imports the fully qualified class names Rector writes.
- Dependency updates (Angular, Yii's debug, Gii and Symfony Mailer 5, Rector, PHPStan, nginx 1.31, actions). TypeScript stays on 6.0, the version Angular 22 supports; Dependabot no longer proposes TypeScript minor or major updates.

## 0.1.1 (2026-12-24)

Fixes for what failed on the first CI run on GitHub.

- **Security:** Yii 2.0.56 and Symfony 7.4.27 / 8.2.2, for advisories published in December 2026 (among them XSS in `Html::renderTagAttributes()` and `Formatter::asUrl()`, and a route alias that bypassed `AccessControl` and `VerbFilter`).
- **CI:** gitleaks ignores the `JwtIssuer` unit test's fixed key (`.gitleaksignore`); CodeQL gets `actions: read`.

## 0.1.0 (2026-12-14)

The first release of the template.

- **API (Yii 2, PHP 8.5, PostgreSQL 18):** a core layer with CRUD controllers (pagination, sorting, accent-insensitive search, optimistic locking, soft delete, audit log), RFC 9457 problem details, English and pt-BR messages, request ids and JSON logs; environment-only configuration.
- **Auth and users:** sign-up with email confirmation, JWT access tokens and rotating refresh tokens in an HttpOnly cookie, password reset and change, rate limits, roles and `<resource>:<action>` permissions, the users admin and `/api/users/me`.
- **OpenAPI 3.1** generated from attributes and committed, browsable at `/api/docs` in development.
- **Angular 22 app:** sign-in and account pages, profile, users admin; Signal Forms, Spartan UI on Tailwind 4, light and dark themes, URL-driven server-side tables, types generated from the API's description.
- **Docker Compose** for development; production images (`web`: nginx with the built app; `api`: PHP-FPM) with a deploy Compose file, a migrate job and a smoke test.
- **CI:** backend, frontend and image workflows, Gitflow and Conventional Commits checks, gitleaks, CodeQL, Dependabot; images pushed to GHCR from `main`.
- **Docs:** getting started, a step-by-step feature guide, twelve ADRs, `USAGE.md`, `AGENTS.md`, and `scripts/rename-template.sh`.
