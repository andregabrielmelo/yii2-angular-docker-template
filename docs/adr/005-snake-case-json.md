# 005. snake_case JSON on both sides

Status: Accepted (2026-12-14)

## Context

Yii's attributes are the table's column names (`created_at`), and its REST layer serializes them as they are. TypeScript usually names fields in camelCase.

## Decision

JSON keeps the snake_case names, in requests and responses. The generated TypeScript types (ADR 011) follow them, and the frontend uses them as they are: no mapping layer on either side.

## Consequences

- A field has one name everywhere: the column, the model, the JSON, the TypeScript, the error map of a 422.
- Frontend code reads `project.created_at` and sends `{ current_password }`.
