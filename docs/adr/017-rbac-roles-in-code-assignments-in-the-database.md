# 017. RBAC with roles and permissions in code, assignments in the database

Status: Accepted (2026-12-25); one role per user superseded by [024](024-several-roles-per-user.md); the wrapper and the check in `checkAccess()` by [026](026-yii-rbac-and-access-control-directly.md)

## Context

The API needs authorization: who may read or change each resource. Yii offers the Access Control Filter (ACF) for simple cases, and RBAC (`yii\rbac`) with two managers: `PhpManager`, which keeps its data in PHP files, and `DbManager`, which keeps it in tables. The REST guide asks controllers to override `checkAccess()`, implemented with RBAC.

The roles and permissions are fixed facts about the application. They should be reviewed and versioned with the code, typed, and the same in every environment. Which role a user has, on the other hand, is data, and changes at runtime through the users admin.

Three alternatives were considered:

- **A custom manager built on `yii\rbac\BaseManager` or `ManagerInterface` that reads the enums**, so that no roles or permissions are stored. It would drop the item tables and `rbac/sync`, but it means about 30 methods to write, most of them throwing "not supported", plus a hand-written `checkAccess()`, and a design Yii users don't expect.
- **Roles as default roles, with a `role` column on the user and a rule** (the guide's "Using Default Roles"). `DbManager::checkAccess()` still reads `auth_assignment`, so this needs a custom manager too, and `rbac/sync` stays. It was tried and dropped as more complex, not less.
- **forecho/yii2-rest-api**, which the REST base layer draws on, authenticates only: there are no roles, and `checkAccess()` isn't overridden.

## Decision

- **Roles and permissions are defined in code**, as the `Role` and `Permission` enums in `app\core\enums`. Permissions are named `<resource>:<read|write>`. A role is only a collection of permissions: `Role::permissions()`.
- **The manager is Yii's own `yii\rbac\DbManager`**, configured once in `config/common.php` (with the cache). Its tables come from a migration with Yii's PostgreSQL schema.
- **`./yii rbac/sync` writes the enums to the item tables** (`auth_item`, `auth_item_child`): it adds and updates the roles and permissions, sets each role's permissions to exactly `Role::permissions()`, and removes what the enums no longer have. It is safe to repeat, and runs on every start of the development `api` container, in the production `migrate` job, and before the tests.
- **The database links users to roles**, in `auth_assignment`. A user has one or more roles ([024](024-several-roles-per-user.md); it was exactly one). `AuthorizationServiceInterface::setRoles()` (`app\core\auth\RbacAuthorizationService`, which wraps the `authManager`) writes them when a user is saved (`user` by default), replacing the previous ones.
- **Access is checked by permission, never by role.** `ActiveController::checkAccess()` maps `index`/`view` to `<resource>:read` and `create`/`update`/`delete`/`clone` to `<resource>:write`, and calls `Yii::$app->user->can()`. A controller without a `$resource` forbids every action. Other controllers use `PermissionFilter`. Checks that depend on the record (for example, not deleting your own account) go in a controller's `checkAccess()` override, after the parent's.

## Consequences

- Adding a resource takes two permission cases, the roles that get them in `Role::permissions()`, and `$resource` on the controller ([the feature guide](../adding-a-feature.md), step 3). `rbac/sync` does the rest on the next start or deploy.
- Roles and permissions exist twice, in the enums and as a copy in the item tables. The copy is only as current as the last `rbac/sync`, and nothing edits the tables by hand: an admin screen for roles would need this decision revisited.
- `rbac/sync` deletes a role that is no longer in the enum, and with it, through the foreign key, every assignment to it. Move a role's users to another role before removing the role.
- `GET /api/users/me` and `?expand=roles,permissions` read the roles and the flattened permissions through the manager, and the frontend's `Permission` enum and `permissionGuard` mirror the backend's. The API enforces every permission itself.
- `auth_assignment.user_id` is text (Yii's schema), so filtering users by role casts the id.
