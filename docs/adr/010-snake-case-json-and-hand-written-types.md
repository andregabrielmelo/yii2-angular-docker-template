# 010. snake_case JSON and hand-written frontend types

Status: Accepted (2026-12-26)

## Context

Yii's attributes are column names (`created_at`), and its REST layer serializes them unchanged. The template once described every endpoint with swagger-php attributes and generated the frontend's types from them. The attributes repeated what the code already said (routes, request models, `fields()`, errors), often at greater length than the actions themselves. No Yii 2 tool infers an OpenAPI description from the code.

## Decision

- JSON uses the snake_case attribute names in both directions, and the frontend uses them as they are. There is no mapping layer.
- There is no OpenAPI description and no API reference page.
- Frontend API types are written by hand: shared ones in `core/types/` (`User`, `CurrentUser`), a feature's in its `types/`. They mirror `fields()` and the request models, and change in the same change as the endpoint.

## Consequences

- A field has one name everywhere: column, model, JSON, TypeScript, and the error map of a 422.
- A backend change no longer breaks the frontend's build, so the tests on both sides have to catch mismatches.
- A generator that reads the PHP code is an open item in [`TODO.md`](../../TODO.md).
