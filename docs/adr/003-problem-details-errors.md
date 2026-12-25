# 003. Errors as RFC 9457 problem details, validation as 422

Status: Accepted (2026-12-14). How errors get their `code` is narrowed by [ADR 019](019-yii-http-exceptions-and-status-codes.md).

## Context

Yii's default error response is its own shape, and its REST layer answers validation failures with a list of `{field, message}`. The frontend, ported from Cartly, reads problem details and a field map.

## Decision

Every error is `application/problem+json` ([RFC 9457](https://www.rfc-editor.org/rfc/rfc9457)), written by `app\core\web\ResponseHandler` from the exception: `type`, `title`, `status`, `detail`, a stable string `code` (a `ProblemCode` enum, or the status's name: `validation_failed`, `stale_record`, `unauthorized`...), and the `requestId` that's also in the logs. Invalid input is **422** with `errors: { field: [messages] }`, keyed by the request's field names.

Code throws (`ApiException`, `ValidationException`, Yii's `HttpException`s); it never builds an error response. An unexpected exception is a 500 whose message is never sent.

## Consequences

- Clients decide on `status` and `code`, never on the text, which is translated (ADR 009).
- The frontend's `problemMessage()` and `fieldErrorsFrom()` work for every endpoint.
- A feature's own error codes are an enum implementing `ProblemCode`.
