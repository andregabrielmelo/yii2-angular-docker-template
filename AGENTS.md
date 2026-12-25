# Coding agent instructions

The rules for any coding agent (Claude Code, GitHub Copilot, Cursor, Codex...) working in this repository, and for people too. Tool-specific files add detail and point here; they must not contradict it. [`CLAUDE.md`](CLAUDE.md) has the commands and the layout; [`.github/instructions/`](.github/instructions/) has the backend's and the frontend's details (Copilot loads them by path); [`docs/php-conventions.md`](docs/php-conventions.md) has the PHP and Yii rules; [`docs/adr/`](docs/adr/) has the reasons. §10 says how agents load all this and work with it.

## 1. Before changing anything

- Read the ADR for the area you're touching before adding a library, a pattern or an abstraction. If a change contradicts one, stop and say so, or write the ADR that supersedes it.
- Build new things the way [Adding a feature, step by step](docs/adding-a-feature.md) does. The `users` feature (`domain/users`, `modules/users`, `frontend/src/app/features/users`) is the reference in the code.
- Search before assuming something is missing: auth, permissions, problem details, soft delete, optimistic locking, auditing, rate limiting, pagination and search already exist in `backend/core` and `frontend/src/app/shared`.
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

- PHP, Composer and `./yii` run in the `api` container (`docker compose exec api ...`), never on the host.
- Every PHP file starts with `declare(strict_types=1)`. Classes are `final` unless they're meant to be extended. Closed sets are native `enum`s.
- Get components with their type, `Instance::ensure('db', Connection::class)`, not `Yii::$app->db` (PHPStan types `Yii::$app` as nullable).
- Settings come from environment variables, read with `env('NAME')` (`backend/GlobalFunctions.php`; `null` when unset). Write the default, cast or required check where it's read: `env('X') ?? 'default'`, `(int) (env('X') ?? 5)`, `filter_var(env('X') ?? '0', FILTER_VALIDATE_BOOL)`, `env('X') ?? throw new InvalidConfigException(...)`. A new one goes in `compose.yaml`, `deploy/compose.prod.yaml` (the `x-api-environment` block), `deploy/env.template` and `backend/.env.example`; one production must have gets no default there (`${VAR:?message}`). An optional `backend/.env` is loaded for PHP outside Compose and never overrides a variable that is set. No `*-local.php` ([ADR 010](docs/adr/010-configuration-from-the-environment.md), [ADR 014](docs/adr/014-env-function-and-dotenv.md)).
- Code the console also runs (`domain/`, `core/`) never reaches for web-only components (`request`, `response`, the signed-in `user`); controllers pass those in. A feature's models, services and enums live in `domain/<feature>/`; its web code in `modules/<feature>/` (`controllers/`, `requests/`, `searches/`, `resources/`).
- Models extend `app\core\db\ActiveRecord`, which turns behaviors on by column (`created_at`, `created_by`, `deleted_at`, `version`). Their rules cover only what a client may set. Generate them with `./yii gii/model` and tidy them.
- Migrations are namespaced (`./yii migrate/create 'app\migrations\Create<Name>Table'`), extend `app\core\db\Migration`, and create any PostgreSQL extension they use (`IF NOT EXISTS`).
- Routes are explicit rules in `config/routes.php`, all under `api/`; an unlisted URL is a 404.
- Controllers extend `app\core\rest\Controller`, or `ActiveController` for CRUD. Business rules live in models and services, not controllers.
- Permissions are `<resource>:<action>` cases of `app\domain\users\Permission`, granted to roles in `Role::permissions()`; `./yii rbac/sync` after changing them. The frontend's `Permission` mirrors the enum.
- Errors are exceptions, never hand-built arrays: `ApiException($status, $code)`, `ValidationException` (`$this->validate($model, $data)`), Yii's `HttpException`s. A feature's codes are an enum implementing `ProblemCode` ([ADR 003](docs/adr/003-problem-details-errors.md)).
- Every message a client sees goes through `Yii::t('app' | 'app/error', ...)`, with its pt-BR entry in `core/messages/pt-BR/` ([ADR 009](docs/adr/009-english-and-pt-br.md)).
- Every endpoint is described with swagger-php's spec attributes (`OpenApi\Spec`, never the deprecated `OpenApi\Attributes`); run `composer openapi` and commit `openapi/openapi.json` ([ADR 011](docs/adr/011-committed-openapi-and-generated-types.md)).
- JSON field names are the snake_case attribute names ([ADR 005](docs/adr/005-snake-case-json.md)).
- Never pass request data straight to `findOne()`, `findAll()` or `where()`: cast it or key it (`findOne((int) $id)`, `['id' => $id]`). Conditions are hash or operator format, or a string with bound `params`; never interpolate a value into SQL, and never take a column name from the request without an allowlist.
- Eager-load relations on lists (`with()`, `joinWith()` to filter or sort by them). Writes to more than one row or table go in `$db->transaction(...)`. Check what `save()` returns.
- `fields()` never includes hashes, tokens or keys; an attribute a client must never set stays out of `rules()`.
- The rest of the PHP and Yii conventions, and which tool checks each, are in [PHP and Yii 2 conventions](docs/php-conventions.md) ([ADR 016](docs/adr/016-php-coding-conventions.md)).
- The production image installs without dev packages, so swagger-php, Gii, the debug module and Codeception aren't there: code that runs in production can't use them.

## 4. Frontend (`frontend/`)

- Node commands run in the `frontend` container (`docker compose exec frontend ...`), or on the host with Node 24.
- Standalone components, signals, `OnPush`. Folders: `core/` (what the app runs on), `shared/` (what features reuse), `features/<feature>/` (`pages/`, `components/`, `services/`, `types/`). Features never import each other; `npm run lint` checks the structure.
- Request and response types come from `ApiSchema<'Name'>` (generated by `npm run api:generate`); field names stay snake_case. Never write an API type by hand.
- Forms are Signal Forms (`form()`, `[formField]`, `submit()`), never reactive forms. A 422's errors go under their fields with `fieldErrorsFrom`; any other failure shows `problemMessage(error, 'fallback')`. Decide on the status and the problem's `code`, never on the text.
- Lists the API pages are TanStack tables in `shared/components/data-table`, their state in the URL (`injectTableQuery`). Destructive actions are confirmed in an alert dialog; success is a toast.
- UI from Spartan (`shared/ui`), styled with the theme's tokens only: no palette colors, no `dark:` variants (`npm run lint` checks).
- Use the API through relative `api/...` URLs; there is no CORS ([ADR 002](docs/adr/002-one-origin-no-cors.md)).

## 5. Security

- The access token lives only in `AuthService`'s memory; never in `localStorage`, `sessionStorage` or a cookie the page can read ([ADR 001](docs/adr/001-jwt-access-and-refresh-tokens.md)).
- Tokens are never stored in clear: refresh, confirmation and reset tokens are `OpaqueToken`s, saved as `OpaqueToken::hash()`. Anything that should end a user's sessions calls `User::endAllSessions()`.
- Links in emails carry their token in the URL fragment (`#token=...`), never the query string, and point at `APP_URL`.
- Never log request variables (beyond `$_GET` in the error and warning files, [ADR 015](docs/adr/015-log-files-beside-stderr.md)), tokens, passwords or email contents. Never put a secret in a query parameter.
- Never `unserialize()` data (use `Json::decode()`). Random values come from `random_int()`, `random_bytes()` or `OpaqueToken`, never `rand`, `mt_rand` or `uniqid`. Passwords go through Yii's `Security`; never `md5` or `sha1` for anything secret. PHPStan rejects these calls.
- Never commit `.env` or real credentials. The development defaults in `compose.yaml` and `.env.example` are fine; production secrets only come from the environment.

## 6. Tests

- Backend: Codeception. `Unit` for classes on their own, `Functional` for HTTP through the whole app in-process. Each test runs in a rolled-back transaction on the test database (`YII_ENV=test`); never the development one. Sign in with `$I->amSignedInAs(Role::Admin)` or `$I->amSignedInWith('x:read')`. Test-only models and endpoints go in `tests/Support/App`, their tables in `tests/Support/Migrations`.
- Frontend: Vitest specs next to what they test; `HttpTestingController` for requests; overlays are found in `document` (`shared/testing`).
- A bug fix comes with the test that would have caught it.

## 7. Style

- LF line endings everywhere; four-space indents in PHP, two elsewhere.
- PHP: PER-CS (PHP-CS-Fixer), PHPStan level 8 with strict rules and disallowed calls, Rector. TypeScript: Prettier, ESLint strictTypeChecked.
- PHP imports every class and writes the short name, never a namespace path. A clashing name gets an alias (`use yii\rest\Controller as YiiController;`). Global functions and constants are called plainly: `is_string()`, never `\is_string()` or `use function is_string;`.
- PHP strings interpolate without unneeded braces: `"role $name"`, `"$user->id"`; braces only for `{$row['id']}`, `{$a->b->c}`, calls, or a name character right after (`"{$count}th"`). `composer cs:fix` does both.
- Comments say why, not what. Doc comments on classes say what they're for.

## 8. Git

Gitflow and Conventional Commits, as [`CLAUDE.md`](CLAUDE.md#git-workflow) describes: `feature/<name>` branches from `develop`, small commits that each build, `<type>(<scope>): <description>`. Never commit to `main` or `develop` directly.

## 9. Done means

Run what applies, and report the real results; never claim a check passed without running it.

```bash
docker compose exec api composer check          # style, PHPStan, Rector, OpenAPI drift
docker compose exec api composer test
docker compose exec frontend npm run format:check
docker compose exec frontend npm run lint
docker compose exec frontend npm test
docker compose exec frontend npm run build
scripts/smoke-test.sh                           # after changing a Dockerfile, deploy/ or nginx
```

After changing an endpoint, also `composer openapi` and `npm run api:generate`, and commit both files. Then read the diff for unrelated changes, secrets and generated files; update the docs (`CLAUDE.md`, this file, `docs/`, an ADR for a significant decision); and say what changed and what you ran.

## 10. Coding agents

These apply on top of everything above, to any AI assistant working here.

**Where the rules load from.** Codex and most agents read this file. Claude Code reads [`CLAUDE.md`](CLAUDE.md), which imports this file, and [`.claude/rules/`](.claude/rules/) by path. Copilot reads [`.github/copilot-instructions.md`](.github/copilot-instructions.md) and [`.github/instructions/`](.github/instructions/) by path. Cursor reads [`.cursor/rules/`](.cursor/rules/) by path. `backend-php` (in `.claude/rules/` and `.cursor/rules/`) is the PHP checklist; `.github/instructions/backend.instructions.md` gives Copilot the same. A rule that changes here or in `docs/php-conventions.md` changes in those files in the same commit ([ADR 017](docs/adr/017-rules-for-coding-agents.md)).

**Follow the repository, not your defaults.** When this repository does something one way, do it that way even if you'd usually do otherwise: problem details, not error arrays; Signal Forms, not reactive forms; `Instance::ensure()`, not `Yii::$app->db`; plain `is_string()`, not `\is_string()`. Copy the `users` feature and `backend/core`, not code from memory or from other projects.

**Don't invent.** Check that a method, option, class or package exists (`backend/vendor`, `frontend/node_modules`, the code here) before using it. Add a dependency only when the user agrees or an ADR calls for it, and pin it the way the others are.

**Fix the code, not the checks.** Never lower the PHPStan level, add a baseline or an `ignoreErrors` entry, disable a PHP-CS-Fixer, Rector or ESLint rule, skip or delete a test, or loosen a type to make something pass. An inline ignore (`// @phpstan-ignore <identifier> (reason)`, `// eslint-disable-next-line <rule> -- reason`) is only for code that is right where the tool is wrong, and you mention it in your summary.

**Generated files are regenerated, never edited**: `backend/openapi/openapi.json` (`composer openapi`), `frontend/src/app/core/types/api-types.ts` (`npm run api:generate`), `composer.lock` and `package-lock.json` (through Composer and npm).

**Stay in scope.** Change what the task needs. No drive-by refactors, renames, reformatting of untouched files or dependency upgrades; suggest them instead. When the task or an ADR is unclear, ask, or state the assumption you made.

**Ask before anything hard to undo**: `docker compose down --volumes`, dropping or rewriting data, force-pushing, rewriting pushed history, or deleting files you didn't create. Commit, push or open a PR only when asked, and then follow §8.

**Report honestly.** Say what changed, which checks from §9 you ran and their real results, what you couldn't run and why, and any ignore or assumption you added. Never say a check passed without running it.

