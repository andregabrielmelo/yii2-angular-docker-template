/**
 * Base path of the API. The browser only ever talks to the app's own origin: in development the
 * dev server proxies `/api` to the API (proxy.conf.mjs), in production the same nginx serves the
 * app and passes `/api` to PHP. The API serves its routes under `api/` itself, so nothing
 * rewrites the path. Feature services build their URLs from it.
 */
export const API_BASE = 'api';

/** The auth endpoints (`/api/auth/...`). */
export const AUTH_PATH = `${API_BASE}/auth`;
