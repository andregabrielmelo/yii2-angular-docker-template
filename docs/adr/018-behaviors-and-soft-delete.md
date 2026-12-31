# 018. Each behavior works on its own; soft delete is opt-in

Status: Accepted (2026-12-31)

## Context

Soft delete once reached into most of the core: `ActiveRecord` (`delete()`, `hardDelete()`, the conditions), a core `ActiveQuery` with its scopes, `ActiveController`, `SearchModel`, the users' lookups and Gii. When `find()` left deleted rows out, Yii's `refresh()`, `findOne()` and relations broke. The other behaviors read soft delete's settings or each other's, so none worked on a plain Yii model. The template then dropped soft delete and made users' deletes real. That left nothing for rows other rows point at: a user is named by every `created_by`, and by the audit log.

yii2tech/ar-softdelete and cornernote/yii2-softdelete split soft delete into a model behavior and a query behavior, and carry features nothing here needs, such as hard and "safe" deletes, and a `delete()` replaced through events. A replaced `delete()` returns false, which makes Yii's `DeleteAction` answer 500.

## Decision

- **`find()` returns every row and `delete()` removes it, as in Yii.** The base classes know nothing about soft delete.
- **A behavior never references another behavior, nor needs the core `ActiveRecord`.** Each works on any Yii ActiveRecord, from Yii's events and its own settings:
  - `AuditLogBehavior` records `created`, `updated` and `removed`.
  - `PositionBehavior` reacts to inserts, updates and deletes.
  - `CloneableBehavior` skips the primary key, the `optimisticLock()` column and its `excludedAttributes`.

  Where behaviors must cooperate, the model wires them.
- **Soft delete is two opt-in behaviors.**
  - `core/behaviors/SoftDeleteBehavior` gives `softDelete()`, `restore()` and `isDeleted`.
    - By default it sets `deleted_at` to the time; null means kept.
    - It saves through `save()`, so the timestamp, blame, audit and optimistic-lock behaviors run (a stale version is a 409), with before and after events in one transaction.
    - Both operations are idempotent.
  - `SoftDeleteQueryBehavior` gives `notDeleted()` and `deleted()`, qualified with the query's alias (call `alias()` first).
- **A model that keeps its deleted rows**:
  - attaches `SoftDeleteBehavior` and gives its query class `SoftDeleteQueryBehavior`;
  - overrides `delete()` as `return $this->softDelete() ? 1 : false;`.
- **The API.**
  - `ActiveController::query()` is the rows the actions reach; a controller that hides deleted records overrides it.
  - `RestoreAction` (`POST …/{id}/restore`, behind `<resource>:restore`) restores a record and returns it.
  - A list's search model leaves deleted records out, or lists only them with `?deleted=true`.
- **Users** are soft-deleted. Their row and roles stay, and the email address is free again: `user_email_unique` covers only rows without `deleted_at`. A deleted user can't sign in, is a 404, and can't be restored through the API.

## Consequences

- Queries, relations, joins and `refresh()` behave as Yii documents. A query, relation or `joinWith()` written by hand on a soft-deleting model includes deleted rows unless it calls `notDeleted()` (on a relation, in its callback).
- The audit log records a soft delete or a restore as `updated`.
- A copy that must not keep a column (a position, so the copy goes last) lists it in `CloneableBehavior::$excludedAttributes`.
