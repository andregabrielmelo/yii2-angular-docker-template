# 027. One JWT, no refresh tokens, kept in localStorage

Status: Accepted (2026-12-26). Supersedes, in [001](001-jwt-access-and-refresh-tokens.md), the refresh token, its cookie, revocation and keeping the access token in memory only; the JWT itself (HS256, `sub`, issuer, audience, leeway) stands.

## Context

Sign-in had two tokens: a 15-minute JWT held in the page's memory, and a refresh token in an HttpOnly cookie, stored hashed, rotated on every use, with reuse detection (a `refresh_token` table, then a `user_session` row per sign-in). `token_version` on the user let a password change, a disabled status or a deletion end every session at once. That is several hundred lines across the API and the Angular app (rotation, the grace window, the cookie, a Web Lock and a BroadcastChannel across tabs, a refresh at startup), and the template doesn't need revocable sessions yet. forecho/yii2-rest-api, one of the template's sources, signs in with a single long-lived JWT.

## Decision

- Signing in returns one access token: a JWT, HS256 with `JWT_SECRET`, whose `sub` is the user's id, valid `ACCESS_TOKEN_TTL` seconds (24 hours).
- `POST /api/auth/refresh`, with a still-valid token, returns a new one. An expired token means signing in again.
- Nothing about tokens is stored: no refresh tokens, no sessions, no `token_version` (a migration drops `refresh_token` and the column). There is no logout endpoint; signing out is the client forgetting its token.
- Every request still finds the user by `sub` among active, not-deleted users, so a disabled or deleted user is refused on their next request.
- The Angular app keeps the token in `localStorage['app.auth.token']`, so a reload and a new tab stay signed in, and refreshes it in its last hour. A `storage` event signs the other tabs in and out.

## Consequences

- Much less code: no cookie, no CSRF question (the API takes no cookies), no rotation, no cross-tab locking.
- Any script running in the page (an XSS) can read the token and use it until it expires, up to 24 hours. The Content-Security-Policy and Angular's escaping are what stand in the way.
- A token can't be revoked. Signing out, changing or resetting the password don't end other devices' tokens; only disabling or deleting the user does. Changing `JWT_SECRET` signs everyone out.
- `TODO.md` keeps the design that would bring refresh tokens and revocable sessions back.
