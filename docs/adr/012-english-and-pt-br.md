# 012. Messages in English and pt-BR

Status: Accepted (2026-12-26)

## Context

The API's messages (errors, validation, emails) reach people, and the first projects using the template have Brazilian users.

## Decision

- English is the source language. pt-BR is the translation, in `resources/messages/pt-BR/` (categories `app` and `app/error`).
- The API picks the language from `Accept-Language` (`params['languages']`) as the request starts, so even a 404 for an unknown route is translated.
- Every message a client sees goes through `Yii::t()` with a literal string. `MessagesTest` fails when a message has no pt-BR entry, or when an entry matches no message.

## Consequences

- Adding a language means a folder of translations and an entry in `params['languages']`.
