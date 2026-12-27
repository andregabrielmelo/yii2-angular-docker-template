# 026. Yii's RBAC and AccessControl directly

Status: Accepted (2026-12-26). Supersedes, in [017](017-rbac-roles-in-code-assignments-in-the-database.md) and [024](024-several-roles-per-user.md), the `AuthorizationServiceInterface` wrapper and the permission check in `ActiveController::checkAccess()`; roles and permissions in code, `rbac/sync`, assignments in the database and several roles per user stand.

## Context

A user's roles went through `AuthorizationServiceInterface` and its only implementation, `RbacAuthorizationService`: four methods (`setRoles`, `rolesOf`, `permissionsOf`, `hasPermission`) that each called one or two methods of the `authManager`, a `yii\rbac\DbManager`. Access was checked twice by hand: `ActiveController::checkAccess()` mapped each action to `<resource>:read|write` and called `user->can()`, and `PermissionFilter` did the same for other controllers. Yii already has both: `DbManager` (`getRolesByUser`, `getPermissionsByUser`, `assign`, `revoke`) and the `AccessControl` filter, whose rules take `permissions` and check them with `user->can()`.

## Decision

- `User` reads and sets its roles through the `authManager`: `roles` (a getter, and a setter whose value is validated by the model's rules and assigned in `afterSave()`, revoking the others; a new user without roles gets `Role::User`) and `permissions` (the sorted permissions of all the roles). Both are `extraFields`.
- `ActiveController` adds an `AccessControl` behaviour built from `$resource` and `permissionActions()`: one `allow` rule per level, `permissions => ['<resource>:<level>']`; anything else is a 403 with the app's message. A controller without `$resource` forbids every action but `options`.
- `checkAccess()` is left for what Yii's REST actions give it: a rule about one record (`UsersController` refuses deleting your own account). It allows everything by default.
- Other controllers configure `AccessControl` themselves. `AuthorizationServiceInterface`, `RbacAuthorizationService` and `PermissionFilter` are gone. The container still binds `yii\rbac\ManagerInterface` to the `authManager`, for `RbacController` and the tests.

## Consequences

- Two classes and a filter fewer; checking a permission is Yii's documented way.
- Role assignment lives with the model that owns it, so the users admin, registration and the tests all go through `User` and its validation.
- Code that needs someone else's permissions asks the `authManager` (`checkAccess($userId, 'users:read')`) directly.
