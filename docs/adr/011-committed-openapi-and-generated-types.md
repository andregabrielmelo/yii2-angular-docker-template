# 011. A committed OpenAPI description and generated frontend types

Status: Superseded by [025](025-no-openapi-description-for-now.md) (2026-12-26). Accepted 2026-12-14.

## Context

The frontend needs the API's request and response shapes. Written by hand, they drift from the API; generated at build time, a change to the API isn't visible in review.

## Decision

Every endpoint is described with swagger-php attributes, next to the code. `composer openapi` writes `backend/openapi/openapi.json` (OpenAPI 3.1), and `npm run api:generate` writes `frontend/src/app/core/types/api-types.ts` from it with openapi-typescript. Both files are committed. CI fails when either is stale, and `OpenApiTest` fails when an action has no description or a description reaches no action.

## Consequences

- A change to the API shows up in review as a diff of `openapi.json`, and a breaking one as a compile error in the frontend.
- The description is browsable in development at `/api/docs` (Scalar). Superseded by [ADR 020](020-public-api-reference-from-the-built-description.md): the reference is public in every environment, served from the exported file.
- swagger-php is a development dependency: the production image doesn't carry it.

## Amendment (2026-12-25)

swagger-php 7 deprecates its classic attributes (`OpenApi\Attributes`) and `OpenApi\Generator`, both removed in 8.0. The template uses the spec attributes (`OpenApi\Spec`) and `OpenApi\Builder`, migrated with the Rector set swagger-php ships (`rector/set/classic-to-spec.php`). The builder leaves out the `Docblocks` augmenter, so descriptions come only from the attributes: the docblocks are written for PHP readers and name internal classes.
