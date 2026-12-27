# 002. One origin for the app and the API, no CORS

Status: Accepted (2026-12-14)

## Context

The Angular app and the API could live on two origins (`app.example.com`, `api.example.com`). That needs CORS, credentials across origins, and a refresh cookie that's `SameSite=None`, which every cross-site request carries.

## Decision

The browser only ever talks to one origin. In development `ng serve` proxies `/api` to the API's nginx; in production the `web` image's nginx serves the built app and passes `/api` to PHP-FPM. Yii serves every route under the `api` prefix, so nothing rewrites paths.

`CorsHelper` and `CORS_ALLOWED_ORIGINS` (empty by default) stay for the day a second origin genuinely needs the API.

## Consequences

- No CORS configuration, no preflight requests, and the refresh cookie can be `SameSite=Strict` (ADR 001; there has been no cookie since [027](027-one-jwt-in-local-storage.md)).
- One nginx config decides the security headers for the app and the API together.
- A mobile app or another site calling the API needs `CORS_ALLOWED_ORIGINS`, or a bearer-only flow (`client: cli`).
