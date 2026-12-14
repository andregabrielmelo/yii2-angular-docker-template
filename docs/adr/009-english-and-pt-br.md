# 009. Messages in English and pt-BR

Status: Accepted (2026-12-14)

## Context

The API's messages (errors, validation, emails) reach people, and the first projects using the template have Brazilian users.

## Decision

English is the source language; pt-BR is the translation, in `common/core/messages/pt-BR/` (categories `app` and `app/error`). The API picks the language from `Accept-Language` as the request starts, so even a 404 for an unknown route is translated. Every message a client sees goes through `Yii::t()`, and `MessagesTest` fails when one has no pt-BR entry.

## Consequences

- Clients decide on status and `code`, never on the message (ADR 003).
- Adding a language is a folder of translations and an entry in `params['languages']`.
