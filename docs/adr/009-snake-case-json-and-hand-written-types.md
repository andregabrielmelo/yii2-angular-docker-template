# 009. snake_case JSON, hand-written frontend types, no OpenAPI description for now

Status: Accepted (2026-12-26)

## Context

Yii's attributes are the table's column names (`created_at`), and its REST layer serializes them as they are; TypeScript usually names fields in camelCase. The template once described every endpoint with swagger-php attributes and generated the frontend's types from the description. The attributes repeated what the code already says (the route, the request model's fields, `fields()`, the errors an action can throw), often at greater length than the action itself, and several classes existed only to carry a schema. No Yii 2 tool infers a description from the code: the OpenAPI packages for Yii are swagger-php underneath, and yii2-apidoc documents PHP classes, not HTTP endpoints.

## Decision

- JSON keeps the snake_case attribute names, in requests and responses, and the frontend uses them as they are: no mapping layer on either side.
- There is no OpenAPI description and no API reference page.
- The frontend's API types are written by hand: shared ones in `core/types/` (`User`, `CurrentUser`), a feature's in its `types/`. They mirror the backend's `fields()` and request models, and change in the same change as the endpoint.

## Consequences

- A field has one name everywhere: the column, the model, the JSON, the TypeScript, the error map of a 422.
- An endpoint is its route, its action and its models; there is nothing else to keep in step on the backend.
- A change to the API no longer shows up as a compile error in the frontend. The tests on both sides catch what the author misses.
- A generator that reads the PHP types and docblocks is an open item in [`TODO.md`](../../TODO.md).
