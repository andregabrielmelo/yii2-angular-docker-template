# 007. No API versioning until it's needed

Status: Accepted (2026-12-14)

## Context

A version in every URL (`/api/v1/users`) costs a prefix and a decision on every route, for a change that may never come. The template's main client is its own frontend, deployed with the API.

## Decision

Routes have no version: `/api/users`. When an endpoint needs an incompatible change that existing clients can't follow, its new version gets a `v2` prefix of its own in `api/config/routes.php`, next to the old route.

## Consequences

- The frontend and the API change together, in one deploy.
- Compatible changes (a new field, a new endpoint) need nothing.
