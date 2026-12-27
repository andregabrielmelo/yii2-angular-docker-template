# 020. A public API reference, served from the built description

Status: Superseded by [025](025-no-openapi-description-for-now.md) (2026-12-26). Accepted 2026-12-25. Replaces [ADR 011](011-committed-openapi-and-generated-types.md)'s development-only `/api/docs`.

## Context

ADR 011 made the API reference (Scalar at `/api/docs`) available in development only. It built the description live from the attributes on every request, so it needed swagger-php, a development dependency the production image doesn't have. Production had no reference at all, even though the description is already generated, committed and checked by CI.

## Decision

- `/api/docs` (the Scalar page) and `/api/docs/openapi.json` (the description) are routes in every environment, open to anyone.
- `DocsController` serves the file `openapi/openapi.json`, the one `./yii openapi/export` writes. It no longer builds the description, so it doesn't depend on `SpecificationBuilderInterface` (the console's `openapi/export` and `openapi/check` still do).
- The production api image builds that file in a stage of its own (`openapi` in `backend/docker/Dockerfile`), with the dev dependencies, from the code the image ships. Only the JSON is copied into `prod`; `backend/.dockerignore` keeps the committed file out.
- The web image's nginx gives `/api/docs` its own CSP (`docs-security-headers.conf`), which allows Scalar's script from jsDelivr (pinned by version and integrity hash) and its fonts from `fonts.scalar.com`. Every other response, the description included, keeps the strict CSP.

## Consequences

- Anyone who can reach the server can read the API's shape: its endpoints, parameters and schemas. Authorization is unchanged; a project that wants the reference private removes the two routes or limits `/api/docs` in nginx.
- In development the page shows the last export, not the code as it is now: run `composer openapi` to see a change (which `composer check` asks for anyway).
- The image always serves the description of its own code, even if a commit skipped the export. CI's `composer check` still fails on a stale committed file, which the frontend's types come from.
- The page loads Scalar from jsDelivr, so the browser needs to reach the CDN, and the docs page's CSP is wider than the app's.
