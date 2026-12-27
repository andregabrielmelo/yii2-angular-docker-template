# 024. A user can have several roles

Status: Accepted (2026-12-25). Supersedes, in [017](017-rbac-roles-in-code-assignments-in-the-database.md), "A user has exactly one role"; the rest of 017 stands. `AuthorizationServiceInterface` below is superseded by [026](026-yii-rbac-and-access-control-directly.md): `User`'s `roles` does the same through the `authManager`.

## Context

ADR 017 gave every user exactly one role: `assignRole()` revoked the others, and the API had one `role` string. In a small company one person often does several jobs, which with one role per user means a role for every combination. Yii's RBAC already supports several: `auth_assignment` takes a row per role (its key is `item_name, user_id`), and `checkAccess()` and `getPermissionsByUser()` combine them.

## Decision

- **A user has one or more roles**, and the permissions of all of them. Access is still checked by permission, never by role.
- `AuthorizationServiceInterface::setRoles(int $userId, list<Role>)` gives a user exactly those roles. It looks every role up first, so a role missing from the RBAC tables (run `./yii rbac/sync`) throws before anything changes. It then revokes only the roles that were removed and assigns only the ones that were added. An empty list throws: a user always has at least one role. `rolesOf()` returns them in the order the `Role` enum declares them.
- **The API uses `roles`, a list**, in place of `role`: `?expand=roles,permissions`, `GET /api/users/me`, and the create and update bodies. Updating replaces the whole list. An empty list, an unknown role or a value that isn't a list is a 422. Leaving `roles` out keeps the user's roles; new users get `["user"]`. Duplicates are dropped.
- The `role` filter on `GET /api/users` stays: it lists the users who have that role, among others.
- An admin can't save their own roles without `admin`, the same lockout protection as before.
- Saving a user is transactional, so the row and its role assignments are written together or not at all.

## Consequences

- A breaking change for clients that read or send `role`. The frontend uses only the generated types, which changed with the API.
- `auth_assignment` needs no migration: the existing single assignments are valid one-element sets.
- A user's permissions are the union of their roles'. A role can't take a permission away that another role gives.
