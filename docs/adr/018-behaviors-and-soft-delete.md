# 018. Each behavior works on its own; no soft delete

Status: Accepted (2026-12-28)

## Context

Soft delete once reached into most of the core: `ActiveRecord` (`delete()`, `hardDelete()`, the conditions), a core `ActiveQuery` with its scopes, `ActiveController`, `SearchModel`, the users' lookups, Gii. First `find()` left deleted rows out, which broke `refresh()`, `findOne()` and relations; then opt-in scopes made every hand-written query remember `notDeleted()`. The other behaviors depended on it too: the audit log, `PositionBehavior` and `CloneableBehavior` each read soft delete's or each other's settings. None worked on a plain Yii model.

## Decision

- `find()` and `delete()` are Yii's: every row, and a real delete. The template has no soft delete.
- A behavior never references another behavior, nor needs the core `ActiveRecord`: each works on any Yii ActiveRecord, from Yii's events and its own settings. `AuditLogBehavior` records `created`, `updated` and `removed`; `PositionBehavior` reacts to inserts, updates and deletes; `CloneableBehavior` skips the primary key, the `optimisticLock()` column and its own `excludedAttributes`.
- Where behaviors must cooperate, the model wires them (its configuration, or a handler of its own).

## Consequences

- Deleting a user deletes the row and revokes their roles in the same transaction (`User::afterDelete()`), since RBAC assignments have no foreign key.
- Queries need no scope, and relations, joins and `refresh()` behave as Yii documents.
- A copy that must not keep a column (a position, so the copy goes last) lists it in `CloneableBehavior::$excludedAttributes`.
- A project that needs soft delete adds it as a behavior of its own, which other behaviors don't know about.
