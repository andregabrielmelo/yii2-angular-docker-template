# 001. JWT access tokens in memory, rotating refresh tokens in a cookie

Status: Accepted (2026-12-14); the library superseded by [023](023-firebase-php-jwt.md)

## Context

The API serves an Angular app and, now and then, scripts and other clients. The sources the template comes from authenticate with bearer tokens (forecho/yii2-rest-api) or sessions. Bearer tokens need no server session and no CSRF protection, but a long-lived token the page can read is stolen by any script that runs in it.

## Decision

- **Access token:** a JWT signed HS256 with `JWT_SECRET`, valid 15 minutes, with claims `sub` (the user), `tv` (the user's `token_version`), `iat`, `exp`, `jti`, `iss` and `aud`, and 30 seconds of leeway for clock drift. The Angular app keeps it in memory only (a signal in `AuthService`) and sends it as `Authorization: Bearer`. Library: `firebase/php-jwt` ([023](023-firebase-php-jwt.md); it was `bizley/jwt` over `lcobucci/jwt`).
- **Refresh token:** an opaque random value in an HttpOnly, `Secure`, `SameSite=Strict` cookie with `Path=/api/auth`, stored only as a hash. It lasts 14 days from its last use and 30 days at most. Every refresh rotates it; a rotated token presented again after a 30-second grace window (two tabs refreshing at once) revokes its whole family.
- **Revocation:** logout revokes the family. Setting a password, disabling or deleting a user bumps `token_version`, which fails every outstanding access token on its next request and revokes every refresh token.
- `refresh` and `logout` only accept a JSON body, which a cross-site form can't send.
- Clients that aren't browsers send `"client": "cli"` and get the refresh token in the body instead of a cookie: one kind of token for everyone.

## Consequences

- A script in the page can use the access token while it runs, but can't keep it past 15 minutes or read the refresh token.
- Every request looks the user up to compare `tv`, which a pure JWT setup avoids; that lookup is what makes revocation immediate.
- Tabs share the session through the cookie and coordinate refreshes (`navigator.locks`, a `BroadcastChannel`), so one tab's refresh doesn't sign the others out.
- The cookie requires HTTPS outside development (`AUTH_COOKIE_SECURE`).
