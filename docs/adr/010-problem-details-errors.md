# 010. Errors as RFC 9457 problem details; a code of its own only when a client needs one

Status: Superseded by [017](017-yii-error-format.md) (2026-12-27)

## Context

Yii's default error response is its own shape, and its REST layer answers validation failures with a list of `{field, message}`. The frontend reads problem details and a field map. Error codes of the app's own tend to multiply (`invalid_credentials`, `session_expired`, both a 401 a client handles the same way), while Yii already has an exception for every status.

## Decision

- Every error is `application/problem+json` ([RFC 9457](https://www.rfc-editor.org/rfc/rfc9457)) (`application/problem+xml` when the client asked for XML), written by `app\core\web\ErrorHandler` from the exception: `type`, `title`, `status`, `detail`, a string `code`, and the `requestId` that's also in the logs. Invalid input is **422** with `errors: { field: [messages] }`.
- Code throws, never builds an error response: Yii's HTTP exceptions with a translated message, whose `code` is the status in snake case (`forbidden`, `not_found`); `ValidationException` (also what a model returned with errors becomes, in `Controller::afterAction()`); Yii's `StaleObjectException`, which the `ErrorHandler` answers as a 409 `conflict`.
- A code of its own exists only when a client must tell two errors with the same status apart: a case of `ErrorCode`, given by an exception implementing `HasErrorCode`. Today: `validation_failed` (422) and `email_not_confirmed` (a 403 the sign-in page tells from a disabled account's).
- `detail` is the exception's message, whatever the exception: an unexpected one is a 500 `internal_server_error` that shows its message, in production too. Code that throws must not put secrets in a message.

## Consequences

- Clients decide on `status` and `code`, never on the text, which is translated ([014](014-english-and-pt-br.md)). The frontend's `problemMessage()` and `fieldErrorsFrom()` work for every endpoint.
- A new error needs no new class unless a client must recognise it among others with the same status; then it gets an `ErrorCode` case and a small exception like `EmailNotConfirmedException`.
- Messages are written where the exception is thrown, through `Yii::t('app/error', ...)` with a literal string, so `MessagesTest` can check every pt-BR translation.
