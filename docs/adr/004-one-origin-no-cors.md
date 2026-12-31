# 004. One origin for the app and the API, no CORS

Status: Accepted (2026-12-26)

## Context

Putting the Angular app and the API on two origins would require CORS, preflight requests and credentials sent across origins.

## Decision

- The browser only talks to one origin. In development `ng serve` proxies `/api` to the API's nginx. In production the `web` nginx serves the app and passes `/api` to PHP-FPM. Yii's routes all start with `api/`, so nothing rewrites paths.
- The frontend calls relative `api/v1/...` URLs.
- `app\core\rest\Controller` keeps Yii's `Cors` filter, fed by `CORS_ALLOWED_ORIGINS` (`CorsHelper`). The variable is empty until a second origin needs the API. The filter never allows credentials: the API reads no cookie, and the bearer token travels in the `Authorization` header.

## Consequences

- No CORS configuration to maintain, and no preflight requests in normal use.
- One nginx config sets the security headers for both the app and the API.
