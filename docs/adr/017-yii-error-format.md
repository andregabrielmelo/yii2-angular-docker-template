# 017. Errors in Yii's own shape, with the field errors and an integer code

Status: Accepted (2026-12-27). Supersedes [010](010-problem-details-errors.md).

## Context

[010](010-problem-details-errors.md) rewrote every error as RFC 9457 problem details, with a string `code` and the request id in the body. That meant a custom `ErrorHandler` that replaced Yii's array, an interface (`HasErrorCode`) to carry the codes, and docs that new contributors had to read before their first error, while Yii already answers every exception in one shape, `{name, message, code, status}`, which its guide and its users know. The one thing Yii's shape lacks is the field errors of a 422. Yii's REST layer answers those with a bare list of `{field, message}`, which a form can't use as it is.

## Decision

- Every error is Yii's shape, written by `yii\web\ErrorHandler::convertExceptionToArray()`: `name` (the status text), `message` (for people, translated), `code` (for programs), `status`. `app\core\web\ErrorHandler` adds only `errors: { field: [messages] }` for a `ValidationException` (also what a model returned with errors becomes, in `Controller::afterAction()`), and turns Yii's `StaleObjectException` into a **409** `ConflictHttpException`.
- `code` is the exception's code: 0 for nearly everything. A code of its own exists only when a client must tell two errors with the same status apart: a case of the int-backed `app\core\exceptions\ErrorCode`, passed as the exception's code by a small exception class. Today: `EmailNotConfirmed = 1` (a 403 the sign-in page tells from a disabled account's) and `ValidationFailed = 2` (422).
- Code throws, never builds an error response: Yii's HTTP exceptions with a translated message, `ValidationException`, `StaleObjectException`.
- With `YII_DEBUG` off (production and the tests), an exception that isn't an HTTP or user exception is a 500 with Yii's generic message: its detail goes to the error log only.
- The request id is in the `X-Request-ID` response header, not the body.

## Consequences

- Clients decide on `status` and `code`, never on the text, which is translated ([014](014-english-and-pt-br.md)). The frontend's `readProblem()`, `problemMessage()` and `fieldErrorsFrom()` read this shape for every endpoint, and its `ErrorCode` mirrors the enum.
- The `Content-Type` of an error is the response format's (`application/json`), as for any other response.
- A new error needs no new class unless a client must recognise it among others with the same status; then it gets an `ErrorCode` case and an exception like `EmailNotConfirmedException`.
- Messages are written where the exception is thrown, through `Yii::t('app/error', ...)` with a literal string, so `MessagesTest` can check every pt-BR translation. A message must still never carry a secret: an HTTP exception's message reaches the client.
