# 013. Authentication: one JWT, refreshable while valid, kept in localStorage

Status: Accepted (2026-12-26)

## Context

Bearer tokens need no server session and no CSRF protection. The template once had a short-lived JWT plus a rotating refresh token in an HttpOnly cookie, with reuse detection and cross-tab coordination. That was several hundred lines, for revocable sessions the template doesn't need yet.

## Decision

- Signing in returns one access token, valid for `ACCESS_TOKEN_TTL` seconds (24 hours):
  - an HS256 JWT signed with `JWT_SECRET` (at least 32 bytes);
  - claims `sub`, `jti`, `iss`, `aud`, `iat`, `nbf` and `exp`;
  - 30 seconds of leeway.
- `POST /api/v1/auth/refresh` trades a still-valid token for a new one.
- `lcobucci/jwt` is used directly. `app\core\auth\Jwt` issues and verifies tokens, and `JwtHttpBearerAuth` hands the verified token to `User::findIdentityByAccessToken()`. A bad token is a 401, even on an optional action.
- Nothing about tokens is stored, and there is no logout endpoint: signing out is the client forgetting its token. Every request looks the user up by `sub` among active users.
- The Angular app keeps the token in `AuthService` and `localStorage['app.auth.token']`, refreshes it in its last hour, and follows other tabs through the `storage` event.

## Consequences

- No cookies and no CSRF question.
- Any script on the page (an XSS) can read the token, so the Content-Security-Policy and Angular's escaping are what protect it.
- A token can't be revoked early. Signing out or changing the password leaves other devices signed in. Disabling or deleting the user ends them, and so does changing `JWT_SECRET`.
- [`TODO.md`](../../TODO.md) keeps the design that would bring refresh tokens back.
