# 023. A Jwt component and JwtHttpBearerAuth over lcobucci/jwt

Status: Accepted (2026-12-26). Supersedes the library in [001](001-jwt-access-and-refresh-tokens.md); the tokens themselves don't change.

## Context

Access tokens were signed and checked with `bizley/jwt`, a Yii wrapper over `lcobucci/jwt`. The wrapper checks nothing until it's given constraints, so `JwtIssuer` built the signer, the key, the clock and four validation constraints itself, and used none of the wrapper's Yii integration (its `JwtHttpBearerAuth` filter, its component). `JwtIssuer` also held the app's rules for the `sub` and `tv` claims, and `User::findIdentityByAccessToken()` called back into it to parse the token that Yii's plain `HttpBearerAuth` handed over as a string. That was two libraries, and token knowledge in three places, for one HS256 token.

`sizeg/yii2-jwt`, which `bizley/jwt` forked, has the shape we want, a `jwt` component and an `AuthMethod` that passes the verified token object to `User::loginByAccessToken()`, but it has had no release since a 2022 beta (lcobucci/jwt 4).

## Decision

- `lcobucci/jwt` (5.x) directly, without a wrapper. `psr/clock` is a direct dependency too: `SystemClock` and the tests' `FrozenClock` use it.
- `app\core\auth\Jwt`, the `jwt` component, follows sizeg's component for one symmetric key. `issue($subject, $claims)` writes `sub`, `jti`, `iss`, `aud`, `iat`, `nbf` and `exp` plus the caller's claims. `loadToken($jwt)` returns the token when it is well-formed and passes `SignedWith` (HS256, `JWT_SECRET`), `StrictValidAt` (with the leeway; `iat`, `nbf` and `exp` required), `IssuedBy` and `PermittedFor`, and `null` otherwise, never throwing for a bad token. `init()` rejects a secret under 32 bytes and an empty issuer or audience.
- `app\core\auth\JwtHttpBearerAuth` (extends Yii's `HttpBearerAuth`) follows sizeg's filter. No `Authorization: Bearer` header means a guest. Otherwise it loads the token and passes the verified `UnencryptedToken`, not the string, to `$user->loginByAccessToken()`; a bad token, or one whose user isn't found, is a 401 with `WWW-Authenticate`, even on an optional action. It has no `auth` callback: there is one identity class.
- `UserService::accessToken()` issues one with `sub` = the user's id, and `User::findIdentityByAccessToken()` accepts only a verified token, reads `sub` (digits) and finds the active user. (The `tv` claim, `token_version`, went with [027](027-one-jwt-in-local-storage.md).)
- The claims, the settings (`JWT_SECRET`, `JWT_ISSUER`, `JWT_AUDIENCE`, `ACCESS_TOKEN_TTL`) and the 30-second leeway stay as they were.

## Consequences

- One library, and each piece of token knowledge in one place: signing and the registered claims in `Jwt`, the header in `JwtHttpBearerAuth`, the user's claims in `User`. `JwtIssuer` and `AccessTokenClaims` are gone.
- `JwtTest` covers the signature, the times and leeway, the issuer and audience and the configuration checks; `UserAccessTokenTest` covers `sub`.
- `PermittedFor` accepts an `aud` list that contains ours. `JwtIssuer` used to reject a list, but a token that passes the signature check was signed with our secret, so it is ours either way.
- Calling `User::findIdentityByAccessToken()` with a raw string finds no one: tokens go through `JwtHttpBearerAuth` (or `Jwt::loadToken()`) first.
