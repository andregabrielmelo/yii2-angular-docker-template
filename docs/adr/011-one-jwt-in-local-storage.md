# 011. Authentication: one JWT, refreshable while valid, kept in localStorage

Status: Accepted (2026-12-26)

## Context

The API serves an Angular app and, now and then, scripts. Bearer tokens need no server session and no CSRF protection. The template once had two tokens: a 15-minute JWT held in the page's memory, and a rotating refresh token in an HttpOnly cookie, stored hashed, with reuse detection, a `token_version` that ended every session on a password change, and cross-tab coordination in the Angular app. That was several hundred lines across both sides, for revocable sessions the template doesn't need yet. forecho/yii2-rest-api, one of its sources, signs in with a single long-lived JWT.

## Decision

- Signing in returns one access token: a JWT signed HS256 with `JWT_SECRET` (at least 32 bytes), with `sub` (the user's id), `jti`, `iss` (`JWT_ISSUER`), `aud` (`JWT_AUDIENCE`), `iat`, `nbf` and `exp`, valid `ACCESS_TOKEN_TTL` seconds (24 hours), with 30 seconds of leeway for clock drift. `POST /api/auth/refresh`, with a still-valid token, returns a new one.
- `lcobucci/jwt` directly, without a Yii wrapper: `app\core\auth\Jwt` (the `jwt` component: `issue()`, and `loadToken()`, which returns the verified token or `null`, never throwing for a bad one) and `JwtHttpBearerAuth`, which passes the verified token to `User::findIdentityByAccessToken()`. A bad token is a 401, even on an optional action.
- Nothing about tokens is stored, and there is no logout endpoint: signing out is the client forgetting its token. Every request finds the user by `sub` among active, not-deleted users.
- The Angular app keeps the token in `AuthService` and `localStorage['app.auth.token']` only, refreshes it in its last hour, and follows other tabs through the `storage` event.

## Consequences

- No cookie, no CSRF question (the API reads no cookies), no rotation, no cross-tab locking.
- Any script running in the page (an XSS) can read the token and use it until it expires. The Content-Security-Policy and Angular's escaping are what stand in the way.
- A token can't be revoked: signing out or changing the password doesn't end other devices' tokens; disabling or deleting the user does. Changing `JWT_SECRET` signs everyone out.
- [`TODO.md`](../../TODO.md) keeps the design that would bring refresh tokens and revocable sessions back.
