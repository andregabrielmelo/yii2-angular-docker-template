/**
 * Base path of the API. The browser only ever talks to the app's own origin: in development the
 * dev server proxies `/api` to the API (proxy.conf.mjs), in production the same nginx serves the
 * app and passes `/api` to PHP. The API serves its routes under `api/` itself, so nothing
 * rewrites the path; its endpoints are under `api/v1/`, the version of their contract (ADR 009).
 * Feature services build their URLs from it.
 */
export const API_BASE = 'api/v1';

/** The auth endpoints (`/api/v1/auth/...`). */
export const AUTH_PATH = `${API_BASE}/auth`;
