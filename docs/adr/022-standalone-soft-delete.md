# 022. Soft delete as a standalone, opt-in behavior

Status: Accepted (2026-12-28)

## Context

[021](021-no-soft-delete-and-independent-behaviors.md) removed soft delete, because it reached into the other behaviors: the audit log, `PositionBehavior` and `CloneableBehavior` each knew about it. With every behavior independent, soft delete can come back without that coupling. The scopes of [020](020-opt-in-soft-delete-scopes.md) worked and are kept.

## Decision

- `SoftDeleteBehavior` is back, attached by `ActiveRecord` as `SoftDeleteBehavior::NAME` with `deleted_at`, and works on any Yii ActiveRecord. It sets its columns through `save()` with `touchAttributes`, in a transaction, and raises its own before and after events.
- No other behavior knows about it, and it knows none: to `AuditLogBehavior` a soft delete or restore is an `updated`, `PositionBehavior` keeps a soft-deleted row in its place, and `CloneableBehavior` copies whatever its relations return. A model that needs more listens to the soft-delete events itself.
- The scopes are 020's: `find()` returns every row; `ActiveQuery::notDeleted()` and `deleted()` add the model's `notDeletedCondition($alias)` and `deletedCondition($alias)`; `ActiveController`, `SearchModel` and the account flows use `notDeleted()`. `delete()` soft-deletes when the model has the behavior, `hardDelete()` deletes, `safeDelete()` deletes unless a foreign key keeps the row.

## Consequences

- A query, relation or join written by hand includes deleted rows unless it calls `notDeleted()`; so does a relation `CloneableBehavior` copies.
- A soft-deleted row keeps its position, so the visible order can have gaps; a model that wants it out of the order clears its position in a soft-delete handler.
- The audit log can't tell a soft delete from another update except by its values (`deleted_at` set or cleared).
