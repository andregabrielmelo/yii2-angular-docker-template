# 012. Authorization: roles and permissions in code, Yii's RBAC and AccessControl

Status: Accepted (2026-12-26)

## Context

The API needs to know who may read or change each resource. The roles and permissions are fixed facts about the application: they should be reviewed and versioned with the code, typed, and the same in every environment. Which roles a user has is data that changes through the users admin, and in a small company one person often does several jobs. A custom RBAC manager that reads enums (about 30 methods, most unsupported), default roles with a `role` column (still needs a custom manager), and a wrapper service over the `authManager` were all tried or weighed and found to add code without adding anything Yii lacks.

## Decision

- **Roles and permissions are defined in code**, as the `Role` and `Permission` enums in `app\core\enums`. Permissions are named `<resource>:<action>` (`users:read`), the resource a case of the `Resource` enum; a role is a set of permissions, `Role::permissions()`.
- **The manager is Yii's `yii\rbac\DbManager`**, its tables from a migration. **`./yii rbac/sync`** writes the enums to the item tables, removing what they no longer have. It is safe to repeat, and runs on every start of the development `api` container, in the production `migrate` job, and before the tests.
- **A user has one or more roles**, assignments in `auth_assignment`, and the permissions of all of them. `UserService` sets them (`register()`, `createUser()`, `updateUser()`: validated with the user's other fields, saved with the user in one transaction; a new user without roles gets `user`), and `User`'s read-only `roles` and `permissions` read them from the `authManager`.
- **Access is checked by permission, never by role**, with Yii's `AccessControl` (`'permissions' => ['users:read']`). `ActiveController` builds its rules from `$resource` (a `Resource` case, not a string) and `permissionActions()` (`read` for index and view, `write` for the rest); without a `$resource` every action but `options` is forbidden. `checkAccess()` is for rules about one record (an admin can't delete their own account).

## Consequences

- A new resource takes a `Resource` case, two permission cases, the roles that get them, and `$resource` on the controller; `rbac/sync` does the rest on the next start or deploy.
- The roles exist twice, in the enums and in the item tables, which are only as current as the last `rbac/sync`. An admin screen for roles would need this decision revisited.
- `rbac/sync` deletes a role no longer in the enum, and with it every assignment to it: move its users first.
- A role can't take away a permission another role gives.
- The frontend's `Permission` enum and `permissionGuard` mirror the backend's; the API enforces every permission itself. `auth_assignment.user_id` is text (Yii's schema), so filtering users by role casts the id.
