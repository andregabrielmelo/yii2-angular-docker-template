# 025. No OpenAPI description for now; hand-written frontend types

Status: Accepted (2026-12-26). Supersedes [011](011-committed-openapi-and-generated-types.md), [020](020-public-api-reference-from-the-built-description.md) and [022](022-api-reference-in-production.md).

## Context

ADR 011 described every endpoint with swagger-php attributes. The attributes repeated what the code already says (the route, the request model's fields, the model's `fields()`, the errors an action can throw), often at greater length than the action itself, and the error responses (401, 403, 404, 409, 422) were copied onto almost every operation. Six classes (`CreateUserRequest`, `CurrentUser`, `UserPage`, ...) existed only to carry a schema. No Yii 2 tool infers the description from the code: the OpenAPI packages for Yii are swagger-php underneath, and yii2-apidoc documents PHP classes, not HTTP endpoints.

## Decision

- The swagger-php attributes, `core/openapi/`, `./yii openapi/export|check`, `openapi/openapi.json`, its `composer check` step, `OpenApiTest`, and the reference at `/api/docs` (its routes, `DocsController`, the Dockerfile's `openapi` stage, the docs page's CSP) are removed, along with swagger-php itself.
- The frontend's API types are written by hand: shared ones in `core/types/` (`User`, `CurrentUser`), the rest in the feature's `types/` or next to the service that sends them. They mirror the backend's `fields()` and request models, with the snake_case names. `api-types.ts`, `ApiSchema` and openapi-typescript are gone.
- A tool that builds the description from PHP types and docblocks, so the code doesn't have to say everything twice, is an open item in [`TODO.md`](../../TODO.md).

## Consequences

- An endpoint is its route, its action and its models; there is nothing else to keep in step on the backend.
- A change to the API no longer shows up as a compile error in the frontend. Whoever changes a response or request shape updates the frontend type in the same change, and the tests on both sides catch what's missed.
- There is no browsable API reference until the tool exists.
