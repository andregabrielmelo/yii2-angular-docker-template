# 010. Errors as RFC 9457 problem details; a code of its own only when a client needs one

Status: Accepted (2026-12-26)

## Context

Yii's default error response is its own shape, and its REST layer answers validation failures with a list of `{field, message}`. The frontend reads problem details and a field map. Error codes of the app's own tend to multiply (`invalid_credentials`, `session_expired`, both a 401 a client handles the same way), while Yii already has an exception for every status.

## Decision

- Every error is `application/problem+json` ([RFC 9457](https://www.rfc-editor.org/rfc/rfc9457)) (`application/problem+xml` when the client asked for XML), written by `app\core\web\ErrorHandler` from the exception: `type`, `title`, `status`, `detail`, a string `code`, and the `requestId` that's also in the logs. Invalid input is **422** with `errors: { field: [messages] }`.
- Code throws, never builds an error response: Yii's HTTP exceptions with a translated message, whose `code` is the status in snake case (`forbidden`, `not_found`); `ValidationException` (also what a model with errors becomes in the `Serializer`); `StaleRecordException`, which `Controller` makes of Yii's `StaleObjectException`.
- A code of its own exists only when a client must tell two errors with the same status apart: a case of `ErrorCode`, given by an exception implementing `HasErrorCode`. Today: `validation_failed` (422), `stale_record` (409), `internal_error` (500) and `email_not_confirmed` (a 403 the sign-in page tells from a disabled account's).
- An unexpected exception is a 500 whose message is never sent; with `YII_DEBUG` on, the problem carries it under `debug`.

## Consequences

- Clients decide on `status` and `code`, never on the text, which is translated ([014](014-english-and-pt-br.md)). The frontend's `problemMessage()` and `fieldErrorsFrom()` work for every endpoint.
- A new error needs no new class unless a client must recognise it among others with the same status; then it gets an `ErrorCode` case and a small exception like `EmailNotConfirmedException`.
- Messages are written where the exception is thrown, through `Yii::t('app/error', ...)` with a literal string, so `MessagesTest` can check every pt-BR translation.
