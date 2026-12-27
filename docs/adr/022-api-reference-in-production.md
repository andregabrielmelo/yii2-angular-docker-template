# 022. The API reference in production too

Status: Superseded by [025](025-no-openapi-description-for-now.md) (2026-12-26). Accepted 2026-12-25. Amends [011](011-committed-openapi-and-generated-types.md): `/api/docs` was development only.

## Context

The API reference at `/api/docs` (Scalar) answered 404 outside development, so a deployed API had no browsable description, though the description itself is committed and checked.

## Decision

- `/api/docs` and `/api/docs/openapi.json` are routes in every environment (`config/routes.php`).
- In development the description is built live from the attributes; elsewhere `DocsController` serves the committed `openapi/openapi.json`, which the production image now copies (swagger-php stays a development dependency).
- The production nginx sends `/api/docs` its own CSP, which also allows `https://cdn.jsdelivr.net` for Scalar's bundle (pinned by version and SRI hash). Scalar's default web fonts are off, so no other origin is needed.

## Consequences

- Anyone who can reach the API can read its description. It names only what clients already call; nothing in it is a secret.
- The page loads a script from jsDelivr. A project that can't depend on a CDN serves the bundle from `web` and drops the extra source from the CSP.
