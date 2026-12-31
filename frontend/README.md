# Frontend

The Angular app: Angular 22 (standalone components, signals, Signal Forms), Tailwind 4 with [Spartan](https://www.spartan.ng) components, Vitest. It runs in Docker Compose with the rest of the stack (`docker compose up -d` at the repository root) at <http://localhost:4200>. Each part's version and docs are in [Stack and references](../docs/references.md#frontend).

## Commands

Run them in the `frontend` container (`docker compose exec frontend npm run lint`), or on your machine with Node 24 after `npm ci`:

```bash
npm start              # ng serve, passing /api to the API (proxy.conf.mjs; API_URL, default http://localhost:8080)
npm run build          # production build, in dist/
npm test               # Vitest, once
npm run lint           # ESLint (strictTypeChecked), plus the theme token and folder structure checks
npm run format:check   # Prettier; npm run format fixes
```

The API's request and response types are written by hand, in snake_case like the JSON: shared ones in `core/types`, a feature's in its `types/`. After changing an endpoint, update the types that mirror it in the same change ([ADR 010](../docs/adr/010-snake-case-json-and-hand-written-types.md)).

## Layout

`src/app/` follows `core/` (what the app runs on), `shared/` (what any feature reuses) and `features/<feature>/` (one folder per feature, which never import each other). `npm run lint:structure` (`scripts/check-structure.mjs`) checks it.

| Folder | What's there |
| --- | --- |
| `core/constants` | `API_BASE`, `AUTH_PATH`, `APP_NAME` |
| `core/enums` | `Permission` (mirrors the backend's), `Theme` |
| `core/interceptors` | `authInterceptor`: the bearer token, refreshed in its last hour; a 401 signs out |
| `core/router` | `authGuard`, `permissionGuard`, `safeReturnUrl`, `takeFragmentParams` |
| `core/services` | `AuthService` (the session), `CurrentUserService` (`/api/v1/users/me`), `ThemeService` |
| `core/types` | `User` and `CurrentUser` (the API's user), `readProblem`/`problemMessage` |
| `shared/components` | the layouts, the top bar (its section links are `SECTIONS`, filtered by permission), the data table, field errors, the theme and password toggles |
| `shared/types` | `Page<T>` and `PageMeta`: a list endpoint's `{items, _meta}` |
| `shared/testing` | specs' helpers: overlays found in `document` (`button`, `dialog`, `menuItem`, `rowAction`), `aPage()`, toasts, `settle()` |
| `shared/ui` | Spartan components (`ng g @spartan-ng/cli:ui <name>`), imported as `@spartan-ng/helm/<name>`, plus `selectLabels()` for a select whose values are ids |
| `shared/validators` | `fieldErrorsFrom`: a 422's field errors on the form's fields |
| `features/auth` | sign in, register, confirm email, forgot and reset password |
| `features/home`, `profile`, `users` | the start page, your profile and password, the users admin |

## The session

- **One token, in storage.** Signing in returns a JWT valid 24 hours, the only token there is ([ADR 013](../docs/adr/013-one-jwt-in-local-storage.md)). `AuthService` keeps it in a signal and in `localStorage['app.auth.token']`, so a reload or a new tab stays signed in, and `authInterceptor` sends it as `Authorization: Bearer` to every `api/` request except the public auth endpoints.
- **Expiry.** The interceptor trades the token for a new one (`POST api/v1/auth/refresh`) in its last hour before sending; calls made while one is on its way share it. A 401 means the token is no longer valid: it forgets the user and sends them to `/auth/login?returnUrl=…`.
- **Signing out** forgets the token; the API keeps nothing to revoke. A `storage` event signs the other tabs in and out with this one.
- **Who is signed in** comes from `GET /api/v1/users/me` (`CurrentUserService`): the user, their roles and permissions. `authGuard` and `permissionGuard` use it; the API enforces every permission itself.

There's no XSRF token: the API takes no cookies, and a cross-site page can't send the bearer token. Any script on the page can read the token, so keep it free of XSS.

## Errors

The API answers every error in Yii's shape (`{name, message, code, status}`, ADR 011): the status and `code` for the page to decide what to do (`code` is 0, or an `ErrorCode` from `core/types/problem.ts`: `EmailNotConfirmed`, `ValidationFailed`), `message` for people, in their language, and on a 422 the `errors` map by snake_case field. `readProblem()` reads it, with the request id from the `X-Request-ID` header. Forms return `fieldErrorsFrom(error, { current_password: form.currentPassword })` from their `submit()` action, and show anything else with `problemMessage(error, 'Could not …')`.

Links in the emails carry their token in the fragment (`/auth/reset-password#token=…`), which the browser never sends to a server; the pages read it with `takeFragmentParams()`, which also clears it from the address bar.
