# 018. Models, enums and services in `core/`

Status: Accepted (2026-12-25). Supersedes the `domain/<feature>/` part of [ADR 013](013-one-yii-application.md).

## Context

ADR 013 put each feature's models, services and enums in `domain/<feature>/`, and kept `core/` for generic framework code. In practice `domain/` held one feature, `users`, whose classes the core already depends on (the JWT identity, the refresh tokens, the RBAC roles). Finding a class meant knowing whether it counted as framework or feature, and the two trees mirrored each other.

## Decision

- Backend code that isn't web code lives in `core/`, in a folder named for its kind: `core/models/` (ActiveRecord models), `core/enums/` (backed enums), `core/services/` (services). A more specific folder wins when one exists: `core/auth/` holds the authorization service next to the token services, `core/exceptions/` the exceptions.
- `domain/` is removed: `User` is in `core/models/`, `Role`, `Permission` and `UserStatus` in `core/enums/`, `UserService` in `core/services/`.
- A feature's web code stays in `modules/<feature>/` (`controllers/`, `requests/`, `searches/`, `resources/`).
- Gii writes models to `app\core\models`.

## Consequences

- One place to look for any model, enum or service; one namespace per kind (`app\core\models\Project`).
- `core/` no longer only holds code that knows nothing about the product: the template's users, and every new feature's models, live there too. The rule from ADR 013 stays: nothing in `core/` reaches for `request`, `response` or the signed-in `user`.
- A large project may want per-feature folders back (`core/models/billing/`); nothing stops that, but it is not the default.
- Code written against 0.2.0 renames its imports: `app\domain\users\X` becomes `app\core\models\User`, `app\core\enums\Role` and so on.
