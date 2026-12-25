# 023. firebase/php-jwt for access tokens

Status: Accepted (2026-12-25). Supersedes the library in [001](001-jwt-access-and-refresh-tokens.md); the tokens themselves don't change.

## Context

Access tokens were signed and checked with `bizley/jwt`, a Yii wrapper over `lcobucci/jwt`. The wrapper checks nothing until it's given constraints, so `JwtIssuer` built the signer, the key, the clock and four validation constraints itself, and used none of the wrapper's Yii integration (its `JwtHttpBearerAuth` filter, its component). That was two libraries to keep current for one HS256 token. `sizeg/yii2-jwt`, the package `bizley/jwt` forked, has had no release since a 2022 beta.

## Decision

- `JwtIssuer` uses `firebase/php-jwt` (`JWT::encode`, `JWT::decode` with a `Key` bound to HS256). It has no dependencies. It checks the signature, the algorithm against the key, the secret's length (32+ bytes for HS256), and `exp`, `nbf` and `iat` with a leeway.
- `JwtIssuer` checks the rest itself: `iss`, `aud` (a string, or an array that contains ours), that `exp` is present, a non-empty string `sub` and an int `tv`.
- The library reads the time and the leeway from static properties (`JWT::$timestamp`, `JWT::$leeway`). `JwtIssuer` sets them from its injected clock and `$leeway` for each `decode()` and restores them afterwards, so tests still move time with a `ClockInterface`.
- `JwtIssuer`'s methods, the claims, the settings (`JWT_SECRET`, `JWT_ISSUER`, `JWT_AUDIENCE`) and the 30-second leeway stay as they were. Tokens issued before the change still validate.
- `psr/clock` is now a direct dependency (it used to come with `bizley/jwt`): `SystemClock`, `RefreshTokenService` and the tests' `FrozenClock` use it.

## Consequences

- One small library in place of two, and `JwtIssuer` no longer configures validation constraints.
- The `iss`, `aud`, `exp`, `sub` and `tv` checks are our code, so `JwtIssuerTest` covers each of them.
- The static time and leeway are global to the process. Code that calls `JWT::decode()` directly gets the library's defaults (the real time, no leeway), not `JwtIssuer`'s settings. Tokens go through `JwtIssuer`.
