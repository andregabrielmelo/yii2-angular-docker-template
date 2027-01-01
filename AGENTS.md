# Coding agent instructions

The rules for any coding agent (Claude Code, GitHub Copilot, Cursor, Codex...) working in this repository, and for people too. Tool-specific files add detail and point here; they must not contradict it. [`CLAUDE.md`](CLAUDE.md) has the commands and the layout; [`.github/instructions/`](.github/instructions/) has the backend's and the frontend's details (Copilot loads them by path); [`docs/php-conventions.md`](docs/php-conventions.md) has the PHP and Yii rules; [`docs/adr/`](docs/adr/) has the reasons. §10 says how agents load all this and work with it.

## 1. Before changing anything

- Read the ADR for the area you're touching before adding a library, a pattern or an abstraction. If a change contradicts one, stop and say so, or write the ADR that supersedes it.
- Build new things the way [Adding a feature, step by step](docs/adding-a-feature.md) does. The `users` feature (`backend/src/domain/users/models/User.php`, `backend/src/domain/users/services/UserService.php`, `backend/src/modules/v1/users`, `frontend/src/app/features/users`) is the reference in the code.
- Search before assuming something is missing: auth, permissions, error responses, optimistic locking, auditing, rate limiting, pagination and search already exist in `backend/src/core` and `frontend/src/app/shared`.
- Keep changes small and focused; don't refactor unrelated code on the way.
- The template stays generic: no product features, names or company-specific code.

## 2. Design principles

When two designs both work, choose the simpler one and say which principle decided it.

- **KISS:** the simplest thing that meets today's requirement. Plain code before a pattern.
- **YAGNI:** no speculative columns, options, extension points or helpers. Build them when a real second case arrives.
- **DRY** for knowledge (a rule, a limit, a message), not for look-alike lines. Extract on the third copy, or the second when they must change together.
- **Fail fast:** a missing setting stops the app at startup; invalid input is a 422 before anything changes.
- **Correctness and security first** when principles collide.

## 3. Backend (`backend/`)

- PHP, Composer and `bin/yii` run in the `api` container (`docker compose exec api ...`), never on the host.
- Every PHP file starts with `declare(strict_types=1)`. Classes are `final` unless they're meant to be extended. Closed sets are native `enum`s.
- Read components from the app, `Yii::$app->db`, `Yii::$app->jwt`: it always has them. PHPStan knows their types from `backend/tools/phpstan/config.php` (yii2-extensions/phpstan); a new component, or a behavior a model attaches, gets a line there.
- Settings come from environment variables, read with `env('NAME')` (`backend/src/GlobalFunctions.php`), which throws when one isn't set. Write no default in the code, only the cast: `env('X')`, `(int) env('X')`, `filter_var(env('X'), FILTER_VALIDATE_BOOL)`. A new one goes in `compose.yaml`, `deploy/compose.prod.yaml` (the `x-api-environment` block), `deploy/env.template` and `backend/.env.example`; one production must have gets no default there (`${VAR:?message}`). An optional `backend/.env` is loaded for PHP outside Compose and never overrides a variable that is set. No `*-local.php` ([ADR 003](docs/adr/003-configuration-from-environment-variables.md)).
- The backend's folders follow pds/skeleton ([ADR 005](docs/adr/005-backend-layout.md)): every class in `src/` (`@app` is `src/`, never the backend folder), `config/`, the web root `public/` (the only folder served), the console `bin/yii`, mail views, translations and the generators' templates in `resources/` (`@resources`), tests in `tests/`, dev tooling in `tools/` (neither is in the production image). Below, `core/`, `domain/`, `modules/`, `commands/` and `migrations/` are folders of `src/`.
- `core/` is the framework layer: what extends Yii (`db/`, `rest/`, `behaviors/`, `auth/`...), with no knowledge of any feature. A feature's own code goes in `domain/<feature>/`, split by kind: `models/`, `queries/`, `services/` (a plain class behind an interface next to it, bound in `config/common.php` and injected by the interface: [ADR 006](docs/adr/006-services-behind-interfaces.md)), `enums/`, `exceptions/`, only those it needs, the namespace following the folder (`app\domain\users\models\User`); a feature's web code goes in `modules/v1/<feature>/` (`controllers/`, `requests/`, `searches/`), its controllers listed in `v1\Module::$controllerMap` ([ADR 005](docs/adr/005-backend-layout.md), [ADR 009](docs/adr/009-versioned-urls.md)). Dependencies go one way: `modules/` and `commands/` use `domain/`, which uses `core/`; `core/` never names a domain class and `domain/` never uses `modules/` (PHPStan checks both: `disallowedNamespaces` in `phpstan.neon`). Code the console also runs (`core/`, `domain/`) never reaches for web-only components (`request`, `response`, the signed-in `user`); controllers pass those in.
- Models extend `app\core\db\ActiveRecord`, which gives every model the same behaviors (typecast, timestamp, blameable, audit); a model unsets the ones its table has no columns for, or that don't apply. `find()` returns every row and `delete()` removes it, as in Yii. A model that keeps its deleted rows (users) attaches `SoftDeleteBehavior` (`softDelete()`, `restore()`, `isDeleted`, on `deleted_at`), overrides `delete()` to call `softDelete()`, and gives its query class `SoftDeleteQueryBehavior` (`notDeleted()`, `deleted()`; call `alias()` first). A query you write on such a model calls `notDeleted()` itself; a controller that hides deleted records overrides `query()` (`UsersController`), and a list's search model filters them; restoring is `RestoreAction`, behind `<resource>:restore`. A behavior never references another behavior nor needs the core `ActiveRecord`: each works on any Yii ActiveRecord, and a model wires them together when it must ([ADR 018](docs/adr/018-behaviors-and-soft-delete.md)). Generate models with `bin/yii gii/model` (its template writes `fields()`, dates through `DateHelper`, `optimisticLock()` and a default-0 rule for a `version` column, and the unsets) and tidy them: rules cover only what a client may set, `fields()` only what clients may see.
- Migrations are namespaced (`bin/yii migrate/create 'app\migrations\Create<Name>Table'`), extend `app\core\db\Migration`, and create any PostgreSQL extension they use (`IF NOT EXISTS`).
- Routes are explicit rules in `config/routes.php`, the endpoints under `api/v1/` and the health check under `api/` ([ADR 009](docs/adr/009-versioned-urls.md)); an unlisted URL is a 404.
- Controllers extend `app\core\rest\Controller`, or `ActiveController` for CRUD. Business rules live in models and services, not controllers.
- Permissions are `<resource>:<action>` cases of `app\domain\users\enums\Permission`, the resource a case of `app\domain\users\enums\Resource`, granted to roles in `Role::permissions()`; `bin/yii rbac/sync` after changing them (the sync exists only in `RbacController`). A user's roles are RBAC assignments in the `authManager` (a `DbManager`): set them through `UserService` (`createUser()`, `updateUser()`, which validate them with the user and save both in one transaction) and read them from `User`'s read-only `roles` and `permissions`, never by hand. `User` mirrors its table: no `password` attribute, only `password_hash`, which the service sets. Controllers check permissions with Yii's `AccessControl` (`'permissions' => ['users:read']`; `ActiveController` builds its rules from `$resource`, a `Resource` case), and a rule about one record goes in `checkAccess()`. The frontend's `Permission` mirrors the enum. Check access by permission, never by role ([ADR 014](docs/adr/014-rbac-roles-in-code.md)).
- Errors are exceptions, never hand-built arrays: Yii's HTTP exceptions with a translated message (`new ForbiddenHttpException(Yii::t('app/error', '...'))`), `ValidationException` (`$this->validate($model, $data)`), Yii's `StaleObjectException` from a stale `version` (the `ErrorHandler` answers 409). The body is Yii's `{name, message, code, status}`, plus `errors` by field on a 422; the request id is in the `X-Request-ID` header. `message` is the exception's message, except for an unexpected exception, which is a 500 with Yii's generic message. `code` is 0 unless a client must tell the error from another with the same status: then it gets an `ErrorCode` case, passed as the code by an exception like `EmailNotConfirmedException` ([ADR 011](docs/adr/011-yii-error-format.md)).
- Every message a client sees goes through `Yii::t('app' | 'app/error', ...)`, with its pt-BR entry in `resources/messages/pt-BR/` ([ADR 012](docs/adr/012-english-and-pt-br.md)).
- JSON field names are the snake_case attribute names ([ADR 010](docs/adr/010-snake-case-json-and-hand-written-types.md)).
- Request data never goes straight into `findOne()` or `where()`, and never into SQL text; `fields()` never returns secrets. These and the other PHP and Yii rules, the Yii 2.0 Cookbook's included (C15 to C23), are in [PHP and Yii 2 conventions](docs/php-conventions.md) ([ADR 007](docs/adr/007-php-conventions.md)).
- The cache is APCu in the `api` container, an `ArrayCache` in the console and the tests ([ADR 016](docs/adr/016-apcu-cache.md)). Cache as C23 of the conventions says.
- The production image installs without dev packages, so Gii, the debug module and PHPUnit aren't there: code that runs in production can't use them.

## 4. Frontend (`frontend/`)

- Node commands run in the `frontend` container (`docker compose exec frontend ...`), or on the host with Node 24.
- Standalone components, signals, `OnPush`. Folders: `core/` (what the app runs on), `shared/` (what features reuse), `features/<feature>/` (`pages/`, `components/`, `services/`, `types/`). Features never import each other; `npm run lint` checks the structure.
- Request and response types are written by hand and mirror the backend's `fields()` and request models, field names in snake_case: shared ones in `core/types/` (`User`, `CurrentUser`), a feature's in its `types/`. Change them in the same change as the endpoint ([ADR 010](docs/adr/010-snake-case-json-and-hand-written-types.md)).
- Forms are Signal Forms (`form()`, `[formField]`, `submit()`), never reactive forms. A 422's errors go under their fields with `fieldErrorsFrom`; any other failure shows `problemMessage(error, 'fallback')`. Decide on the status and the problem's `code`, never on the text.
- Lists the API pages are TanStack tables in `shared/components/data-table`, their state in the URL (`injectTableQuery`). Destructive actions are confirmed in an alert dialog; success is a toast.
- UI from Spartan (`shared/ui`), styled with the theme's tokens only: no palette colors, no `dark:` variants (`npm run lint` checks).
- Use the API through relative `api/v1/...` URLs; there is no CORS ([ADR 004](docs/adr/004-one-origin-no-cors.md)).

## 5. Security

- The access token lives in `AuthService` and `localStorage['app.auth.token']` only; never in `sessionStorage`, a cookie, a URL or a log ([ADR 013](docs/adr/013-one-jwt-in-local-storage.md)). Keep the page free of XSS: any script on it can read the token.
- Tokens are never stored in clear: confirmation and reset tokens are `OpaqueToken`s, saved as `OpaqueToken::hash()`. The access token comes from `UserService::accessToken()`; it is the only token, and can't be revoked before it expires ([ADR 013](docs/adr/013-one-jwt-in-local-storage.md)).
- Links in emails carry their token in the URL fragment (`#token=...`), never the query string, and point at `APP_URL`.
- Never log request variables (beyond `$_GET` in the error and warning files, [ADR 015](docs/adr/015-log-files.md)), tokens, passwords or email contents. Never put a secret in a query parameter.
- Never commit `.env` or real credentials. The development defaults in `compose.yaml` and `.env.example` are fine; production secrets only come from the environment.

## 6. Tests

- Backend: PHPUnit ([ADR 008](docs/adr/008-phpunit.md)). `tests/Unit/` (extends `tests\Support\TestCase`) for classes on their own, `tests/Functional/` (extends `ApiTestCase`) for HTTP through the whole app in-process. Each test runs in a rolled-back transaction on the test database (`tests/bootstrap.php` sets `DB_DSN` to `DB_TEST_DSN`; `tests/bin/yii` migrates it); never the development one. Sign in with `$this->signInAs(Role::Admin)` or `$this->signInWith('x:read')`; `$this->get()`, `post()`, `patch()`, `delete()` return a `TestResponse`. Test-only models and endpoints go in `tests/Support/App`, their tables in `tests/Support/Migrations`.
- Frontend: Vitest specs next to what they test; `HttpTestingController` for requests; overlays are found in `document` (`shared/testing`).
- A bug fix comes with the test that would have caught it.

## 7. Style

- LF line endings everywhere; four-space indents in PHP, two elsewhere.
- PHP follows PSR-1, PSR-4 and PER-CS ([conventions](docs/php-conventions.md#s-standards) S): one class per file, named and placed as its namespace says; a file declares symbols or has side effects, never both. Names, comments and log messages are in English; user-facing text goes through `Yii::t()`.
- Clean code ([conventions](docs/php-conventions.md#d-clean-code) D): names that say what a thing is, small functions that do one thing, three parameters at most, no boolean flag arguments, conditions in well-named methods.
- PHP tools: PER-CS (PHP-CS-Fixer), PHPStan level 8 with strict rules, disallowed calls, PHPUnit and deprecation rules, PHP Mess Detector (`phpmd.xml`), Rector, and the Composer checks (normalize, PSR-4, require-checker, unused). TypeScript: Prettier, ESLint strictTypeChecked.
- PHP style is what `composer cs:fix` writes (imported classes, plain `is_string()`, `"$name"` without braces); PHPStan rejects unsafe calls (`unserialize`, `rand`, `md5`...). Don't hand-format against them.
- Comments say why, not what. Doc comments on classes say what they're for.

## 8. Git

Gitflow and Conventional Commits, as [`CLAUDE.md`](CLAUDE.md#git-workflow) describes: `feature/<name>` branches from `develop`, small commits that each build, `<type>(<scope>): <description>`. Never commit to `main` or `develop` directly.

## 9. Done means

Run what applies, and report the real results; never claim a check passed without running it.

```bash
docker compose exec api composer check          # validate, normalize, PSR-4, style, PHPStan, PHPMD, Rector, deps
docker compose exec api composer test
docker compose exec frontend npm run format:check
docker compose exec frontend npm run lint
docker compose exec frontend npm test
docker compose exec frontend npm run build
scripts/smoke-test.sh                           # after changing a Dockerfile, deploy/ or nginx
```

After changing an endpoint, also update the frontend types that mirror it. Then read the diff for unrelated changes, secrets and generated files; update the docs (`CLAUDE.md`, this file, `docs/`, an ADR for a significant decision); and say what changed and what you ran.

## 10. Coding agents

How AI assistants work here, on top of the rules above ([ADR 019](docs/adr/019-rules-for-coding-agents.md)). Claude Code gets this file through `CLAUDE.md` and short path-scoped rules from `.claude/rules/`; Copilot, Cursor and Codex read it directly or through a pointer.

- Follow this repository over your defaults: copy the `users` feature and `backend/src/core`, not code from memory.
- Check the official docs in [`docs/references.md`](docs/references.md) (the Yii 2 guide and API, the PHP manual, Angular, Spartan...), not memory, and check that a method, option or package exists in the installed version (`backend/vendor`, `frontend/node_modules`) before using it. Add a dependency only when the user agrees or an ADR calls for it.
- Fix the code, not the checks: never lower PHPStan, add a baseline or `ignoreErrors`, disable a fixer, PHPMD, Rector or ESLint rule, whitelist a symbol for composer-require-checker, or skip a test to get green. An inline ignore (`@phpstan-ignore`, `@SuppressWarnings("PHPMD.<Rule>")`) needs its identifier and a reason, and goes in your summary.
- Regenerate generated files (lock files); never edit them.
- Stay in scope: no drive-by refactors, reformatting or upgrades. If the task or an ADR is unclear, ask or state your assumption.
- Ask before anything hard to undo (`down --volumes`, dropping data, force-pushing). Commit, push or open a PR only when asked.
- Report what changed, the §9 checks you ran with their real results, and what you didn't run.
