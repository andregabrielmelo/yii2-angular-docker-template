# 011. Errors in Yii's own shape, plus field errors and an integer code

Status: Accepted (2026-12-27)

## Context

The template once rewrote every error as RFC 9457 problem details, with a string code and the request id in the body. That needed a custom error handler, an interface to carry the codes, and documentation to read before throwing a first error. Yii already answers every exception in one shape, `{name, message, code, status}`. The only thing that shape lacks is per-field errors for a 422. Yii's REST layer sends those as a bare `{field, message}` list, which a form can't use as it is.

## Decision

- Every error is Yii's shape, from `convertExceptionToArray()`: `name`, `message` (translated, for people), `code` (for programs) and `status`.
- `app\core\web\ErrorHandler` adds only two things:
  - `errors: {field: [messages]}` for a `ValidationException`. A model returned with errors becomes one, in `Controller::afterAction()`.
  - Yii's `StaleObjectException` becomes a **409**.
- `code` is 0 unless a client must tell two errors with the same status apart. Then it is a case of the int-backed `ErrorCode`, passed by a small exception class. Today there are two: `EmailNotConfirmed = 1` and `ValidationFailed = 2`.
- Code throws and never builds an error response itself.
- With `YII_DEBUG` off (production and the tests), an unexpected exception is a 500 with Yii's generic message. The details go to the error log only.
- The request id is sent in the `X-Request-ID` header.

## Consequences

- Clients decide on `status` and `code`, never on the translated text ([012](012-english-and-pt-br.md)). The frontend's `problemMessage()` and `fieldErrorsFrom()` read this shape for every endpoint, and its `ErrorCode` mirrors the enum.
- Messages are written where the exception is thrown, through `Yii::t('app/error', ...)`. An HTTP exception's message reaches the client, so it must never carry a secret.
