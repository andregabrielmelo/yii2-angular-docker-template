# 020. Soft-deleted rows are left out where asked, not by `find()`

Status: Superseded by [022](022-standalone-soft-delete.md) (2026-12-28), which keeps its scopes

## Context

`ActiveRecord::find()` used to start every query with a not-deleted scope, and `withDeleted()` and `deleted()` changed it. That made every Yii method that reloads through `find()` miss a record that was just soft-deleted (`refresh()` returned false and kept stale values), which needed overrides, and the scope had to be kept by hand through clones, aliases and `joinWith()`. Yii's own `find()` returns every row, which is what its docs, Gii and other developers expect.

## Decision

- `find()` is plain Yii: every row.
- `ActiveQuery::notDeleted()` and `deleted()` add the model's conditions, `ActiveRecord::notDeletedCondition($alias)` and `deletedCondition($alias)`, qualified with the query's alias (call `alias()` first). They are `deleted_at` is or isn't null for a model with `SoftDeleteBehavior`, and `null` (no condition) for one without; a model with another column overrides both.
- Where a client sees records, they are left out: `ActiveController`'s index, view, update and delete find them through `notDeleted()` (a soft-deleted record is a 404), `SearchModel::search()` starts from `find()->notDeleted()`, and the account flows (`UserActiveQuery::active()`, the email lookup) use it too.
- Code reaches the behavior through `$record->getBehavior(SoftDeleteBehavior::NAME)`; `delete()` soft-deletes when the model has one.

## Consequences

- A query written by hand, a relation, or a `joinWith()` includes deleted rows unless it calls `notDeleted()` (on a relation, through its callback: `->joinWith(['item' => fn($q) => $q->notDeleted()])`).
- Yii's `refresh()`, `findOne()` and relations work as documented.
