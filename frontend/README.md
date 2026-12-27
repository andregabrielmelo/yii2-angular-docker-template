# Frontend

The Angular app: Angular 22 (standalone components, signals, Signal Forms), Tailwind 4 with [Spartan](https://www.spartan.ng) components, Vitest. It runs in Docker Compose with the rest of the stack (`docker compose up -d` at the repository root) at <http://localhost:4200>.

## Commands

Run them in the `frontend` container (`docker compose exec frontend npm run lint`), or on your machine with Node 24 after `npm ci`:

```bash
npm start              # ng serve, passing /api to the API (proxy.conf.mjs; API_URL, default http://localhost:8080)
npm run build          # production build, in dist/
npm test               # Vitest, once
npm run lint           # ESLint (strictTypeChecked), plus the theme token and folder structure checks
npm run format:check   # Prettier; npm run format fixes
```

The API's request and response types are written by hand, in snake_case like the JSON: shared ones in `core/types`, a feature's in its `types/`. After changing an endpoint, update the types that mirror it in the same change ([ADR 025](../docs/adr/025-no-openapi-description-for-now.md)).

## Layout

`src/app/` follows `core/` (what the app runs on), `shared/` (what any feature reuses) and `features/<feature>/` (one folder per feature, which never import each other). `npm run lint:structure` (`scripts/check-structure.mjs`) checks it.

| Folder | What's there |
| --- | --- |
| `core/constants` | `API_BASE`, `AUTH_PATH`, `APP_NAME` |
| `core/enums` | `Permission` (mirrors the backend's), `Theme` |
| `core/interceptors` | `authInterceptor`: the bearer token, refresh on 401 |
| `core/router` | `authGuard`, `permissionGuard`, `safeReturnUrl`, `takeFragmentParams` |
| `core/services` | `AuthService` (the session), `CurrentUserService` (`/api/users/me`), `ThemeService` |
| `core/types` | `User` and `CurrentUser` (the API's user), `readProblem`/`problemMessage` |
| `shared/components` | the layouts, the top bar, the data table, field errors, the theme and password toggles |
| `shared/ui` | Spartan components (`ng g @spartan-ng/cli:ui <name>`), imported as `@spartan-ng/helm/<name>` |
| `shared/validators` | `fieldErrorsFrom`: a 422's field errors on the form's fields |
| `features/auth` | sign in, register, confirm email, forgot and reset password |
| `features/home`, `profile`, `users` | the start page, your profile and password, the users admin |

## The session

- **Access token in memory.** Signing in returns a JWT valid 15 minutes. `AuthService` keeps it in a signal, never in storage, and `authInterceptor` sends it as `Authorization: Bearer` to every `api/` request except the public auth endpoints.
- **Refresh token in a cookie.** The API sets it HttpOnly, `SameSite=Strict`, on `/api/auth` only; the app never sees it. `AuthService.refresh()` trades it for a new access token (and a new cookie). Calls made while one is on its way share it.
- **Reloads.** A new tab or a reload has no token, so `app.config.ts` refreshes once at startup: that restores the session, or finds there is none.
- **Expiry.** The interceptor refreshes a token in its last minute before sending, and on a 401 refreshes once and retries. When that fails too, the session is over: it forgets the user and sends them to `/auth/login?returnUrl=…`.
- **Tabs.** Refreshes are serialized across tabs with the Web Locks API, and a `BroadcastChannel` tells the other tabs about signing in and out.
- **Who is signed in** comes from `GET /api/users/me` (`CurrentUserService`): the user, their role and permissions. `authGuard` and `permissionGuard` use it; the API enforces every permission itself.

There's no XSRF token: a cross-site page can't send the bearer token, and the API takes refresh and logout only with a JSON body.

## Errors

The API answers every error with problem details (`application/problem+json`): `code` (`validation_failed`, `email_not_confirmed`, or the status in snake case: `unauthorized`, `forbidden`...) for the page to decide what to do, `detail` for people, in their language, and on a 422 the `errors` map by snake_case field. Forms return `fieldErrorsFrom(error, { current_password: form.currentPassword })` from their `submit()` action, and show anything else with `problemMessage(error, 'Could not …')`.

Links in the emails carry their token in the fragment (`/auth/reset-password#token=…`), which the browser never sends to a server; the pages read it with `takeFragmentParams()`, which also clears it from the address bar.
