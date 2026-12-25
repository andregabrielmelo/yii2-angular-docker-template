# 014. Roles as RBAC default roles, stored on the user

Status: Accepted (2026-12-24)

## Context

Roles and permissions are defined in code, as the `Role` and `Permission` enums in `app\domain\users`. Access checks go through Yii's RBAC: `ActiveController::checkAccess()` and `PermissionFilter` call `Yii::$app->user->can('<resource>:<read|write>')`, as the Yii guide recommends for REST controllers. Until now, a user's role was an RBAC assignment: a row in `auth_assignment`, written by `Rbac::assignRole()`. A user has exactly one role, so the assignment was really a property of the user kept in another table. Its `user_id` is text, so filtering users by role needed a cast and a subquery, and every place that saved a user had to write the assignment as well.

The Yii guide's "Using Default Roles" section covers this case: a role column on the user table, with roles that are default roles and a rule that decides which one applies.

## Decision

- The role is a column: `user.role`, `varchar(64)`, `NOT NULL`, default `'user'`. The model validates it against `Role::values()`. There is no CHECK constraint: roles change in the enum without a migration.
- Every role is a default role (`authManager.defaultRoles = Role::values()`), and `rbac/sync` attaches `app\domain\users\RoleRule` to each one. The rule grants a role when the user's `role` column names it. For the signed-in user it reads the already-loaded identity.
- `authManager` is `app\core\rbac\DefaultRoleManager`, a `DbManager` with no assignments. `DbManager::checkAccess()` reads `auth_assignment` on every check, so this subclass returns none. `getRolesByUser()` and `getPermissionsByUser()` work through the rule. `assign()`, `revoke()`, `revokeAll()` and `getUserIdsByRole()` throw `NotSupportedException`.
- `auth_assignment` is dropped. Migration `M261224100000AddUserRole` copies each user's role into the column first. `auth_item`, `auth_item_child` and `auth_rule` stay, and `./yii rbac/sync` still writes them from the enums on every start and deploy.

## Consequences

- `checkAccess()`, `can()`, `PermissionFilter` and the frontend are unchanged. The API's responses are the same: `role` still comes with `?expand=role` and from `/api/users/me`.
- Changing a user's role is an ordinary attribute change, and it applies on their next request. Filtering by role is a plain `WHERE role = ...`.
- One role per user is now built into the schema. Several roles per user, or extra permissions for a single user, would need assignments back: drop `DefaultRoleManager`, restore `auth_assignment`, and supersede this record.
- Before removing a role from the enum, move its users to another role. `rbac/sync` deletes the role, and users still holding it lose every permission.
- Tests that need permissions outside the enum (`amSignedInWith()`) create a throwaway default role with `RoleRule` and set it on the user. The test's transaction rolls it back.
