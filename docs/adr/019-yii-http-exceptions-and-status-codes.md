# 019. Yii's HTTP exceptions, with a code from the status

Status: Accepted (2026-12-25). Narrows how [ADR 003](003-problem-details-errors.md) gives errors a `code`.

## Context

ADR 003 makes every error a problem details document with a `code` for programs. Errors got their code from `ApiException($status, $code)` and a feature's enum of codes (`AuthError`). Most of those codes said no more than the status (`session_expired` and `invalid_credentials` were both a 401 a client handles the same way), and every new error meant a new enum case next to Yii's own exceptions, which already exist for every status.

## Decision

- Code throws Yii's HTTP exceptions (`UnauthorizedHttpException`, `ForbiddenHttpException`, `BadRequestHttpException`, `NotFoundHttpException`, `TooManyRequestsHttpException`...) with a translated message. `ResponseHandler` gives them the status in snake case as their `code` (`forbidden`, `not_found`).
- A code of its own is kept only when a client must tell two errors with the same status apart. It is a case of `ErrorCode`, given by an exception implementing `HasErrorCode`. Today: `validation_failed` (422), `stale_record` (409), `internal_error` (500) and `email_not_confirmed` (`EmailNotConfirmedException`, a 403 the sign-in page tells from a disabled account's).
- `ApiException` and `AuthError` are removed.

## Consequences

- The codes clients see changed: `invalid_credentials` and `session_expired` are `unauthorized`, `account_disabled` and `own_account` are `forbidden`, `invalid_link` is `bad_request`. Clients that need the distinction read the status (the reset-password page treats a 400 as a bad link) or the `detail`, which is for people.
- A new error needs no new class or enum case unless a client must recognise it among others with the same status; then it gets an `ErrorCode` case and a small exception like `EmailNotConfirmedException`.
- Messages are written where the exception is thrown, through `Yii::t('app/error', ...)` with a literal string, so the messages test can check every pt-BR translation.
