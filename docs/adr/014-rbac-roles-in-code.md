# 014. Authorization: roles and permissions in code, Yii's RBAC and AccessControl

Status: Accepted (2026-12-26)

## Context

Roles and permissions are fixed facts about the application: they should be typed, reviewed with the code, and identical in every environment. Which roles a user has is data, and one person often has several. A custom RBAC manager reading enums, default roles with a `role` column and a wrapper service over `authManager` were tried or weighed, and each added code without adding anything Yii lacks.

## Decision

- **Defined in code**: the `Role` and `Permission` enums in `app\domain\users\enums`.
  - Permissions are `<resource>:<action>` (`users:read`), and the `Resource` enum names the resources.
  - A role is a set of permissions, given by `Role::permissions()`.
- **Stored by Yii's `DbManager`**, with tables created by a migration. `bin/yii rbac/sync` writes the enums to the item tables and removes what they no longer list. It is safe to repeat, and runs when the development `api` container starts, in the production `migrate` job, and before the tests.
- **A user has one or more roles**, as assignments in `auth_assignment`. `UserService` sets them, validated and saved together with the user in one transaction; a new user without roles gets `user`. `User`'s read-only `roles` and `permissions` read them.
- **Access is checked by permission, never by role**, with Yii's `AccessControl` (`'permissions' => ['users:read']`).
  - `ActiveController` builds its rules from `$resource` (a `Resource` case) and `getPermissionActions()`: `read` for index and view, `write` for the rest.
  - Without a `$resource`, every action except `options` is forbidden.
  - `checkAccess()` holds rules about a single record.

## Consequences

- A new resource needs a `Resource` case, its permission cases, the roles that get them, and `$resource` on its controller.
- The item tables are only as current as the last `rbac/sync`. A role removed from the enum takes its assignments with it, so move its users first.
- A role can't take away a permission another role gives.
- The frontend's `Permission` mirrors the enum, but the API enforces every check itself.
