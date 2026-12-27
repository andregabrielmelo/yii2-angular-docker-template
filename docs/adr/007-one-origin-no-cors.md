# 007. One origin for the app and the API, no CORS

Status: Accepted (2026-12-26)

## Context

The Angular app and the API could live on two origins (`app.example.com`, `api.example.com`). That needs CORS, preflight requests, and credentials across origins.

## Decision

- The browser only ever talks to one origin. In development `ng serve` proxies `/api` to the API's nginx; in production the `web` image's nginx serves the built app and passes `/api` to PHP-FPM. Yii serves every route under the `api` prefix, so nothing rewrites paths.
- The frontend calls the API through relative `api/...` URLs.
- `app\core\rest\Controller` keeps Yii's `Cors` filter, fed by `CORS_ALLOWED_ORIGINS` (`CorsHelper`). It is empty in the template: it is there for the day a second origin needs the API.

## Consequences

- No CORS configuration to maintain and no preflight requests in normal use.
- One nginx config decides the security headers for the app and the API together.
- A mobile app's web view or another site calling the API sets `CORS_ALLOWED_ORIGINS`.
