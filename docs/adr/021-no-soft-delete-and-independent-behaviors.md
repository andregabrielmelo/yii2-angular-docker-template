# 021. No soft delete; each behavior works on its own

Status: Accepted (2026-12-28). Its first decision, no soft delete, is superseded by [022](022-standalone-soft-delete.md); the rest holds.

## Context

Soft delete ([020](020-opt-in-soft-delete-scopes.md)) reached into most of the core: `ActiveRecord` (`delete()`, `hardDelete()`, `safeDelete()`, the conditions), a core `ActiveQuery` with its scopes, `ActiveController`, `SearchModel`, the users' table and lookups, the migration template and Gii. Every hand-written query, relation and join had to remember `notDeleted()`. The other behaviors depended on it too: the audit log listened to its events and skipped the update it saved with, `PositionBehavior` took soft-deleted rows out of the order and put restored ones back, and `CloneableBehavior` read the soft-delete, position and timestamp behaviors' settings to decide what not to copy, and filtered relations with `notDeleted()`. A model couldn't use one of them without the others' rules, and none worked on a plain Yii model.

## Decision

- No soft delete in the template. `find()` and `delete()` are Yii's: every row, and a real delete. Soft delete is kept on its own branch and pull request while it is reconsidered.
- A behavior never references another behavior, nor needs the core `ActiveRecord`: each works on any Yii ActiveRecord, from Yii's own events and its own settings. `AuditLogBehavior` records `created`, `updated` and `removed`; `PositionBehavior` reacts to inserts, updates and deletes; `CloneableBehavior` skips the primary key, the `optimisticLock()` column and its own `excludedAttributes`.
- Where behaviors must cooperate, the model wires them (its configuration, or a handler of its own), not the behaviors.

## Consequences

- Deleting a row deletes it. A user's delete also revokes their roles, in the same transaction (`User::afterDelete()`), since RBAC assignments don't point at the user with a foreign key.
- Queries need no scope, and relations, joins and `refresh()` behave as Yii documents.
- A model whose copies must not keep a column (a position, so the copy goes last) lists it in `CloneableBehavior::$excludedAttributes`. Timestamps and blame need nothing: Yii's behaviors set them on the copy's insert.
- A project that needs soft delete adds it as a behavior of its own, which other behaviors don't know about; to the audit log, a soft delete is an update.
