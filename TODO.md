# To do

Open items to analyze and decide on later. When one is done, remove it here and record the decision (an ADR, if it's a significant one).

## Refresh tokens and revocable sessions

Sign-in is one 24-hour JWT for now, kept in the browser's `localStorage`, with nothing stored on the server ([ADR 013](docs/adr/013-one-jwt-in-local-storage.md)). That removed the refresh cookie, the `user_session` table, `token_version`, the logout endpoint, the `"client": "cli"` mode and `bin/yii token/prune`. It costs three things:

- any script on the page (an XSS) can read the token and use it for up to a day;
- a token can't be revoked: signing out, or changing or resetting the password, doesn't end other devices' tokens (disabling or deleting the user does, since every request looks the user up);
- tokens are long-lived, where 15 minutes used to be enough.

The design to bring back when a project needs it (it was built and tested once, on this branch's history):

- **Two tokens.** A 15-minute JWT kept only in `AuthService`'s memory. A refresh token, a random `OpaqueToken`, in an HttpOnly, `Secure`, `SameSite=Strict` cookie on `/api/v1/auth` (`AUTH_COOKIE_SECURE` off for plain-HTTP development). Clients that aren't browsers send `"client": "cli"` and get it in the body.
- **A `user_session` row per sign-in**, with:
  - `user_id`;
  - `token_hash` (SHA-256 of the current refresh token, unique) and `previous_token_hash`;
  - `rotated_at`;
  - a sliding `expires_at` (`REFRESH_TOKEN_TTL`, 14 days) and `max_expires_at` (`REFRESH_TOKEN_MAX_TTL`, 30 days);
  - `revoked_at`, `user_agent`, `ip`.
- **Rotation in place.** Each refresh replaces `token_hash` with one conditional `UPDATE ... WHERE id = ? AND token_hash = ? AND revoked_at IS NULL`, so of two concurrent refreshes only one rotates. The other, and the previous token within 30 seconds (two tabs), get an access token and no new cookie. The previous token after that means it was copied, and the session is revoked.
- **Revocation.** `logout` revokes the session. `token_version` on the user, carried in the JWT as `tv`, is bumped on a password change, a disabled status or a deletion, which fails every access token and revokes every session (`UserService::endAllSessions()`).
- **Cleanup.** `bin/yii token/prune`, run daily, deletes expired and revoked sessions.
- **Frontend.**
  - At startup the app refreshes once to restore the session.
  - The interceptor refreshes in the token's last minute, and on a 401 refreshes once and retries.
  - A Web Lock serializes refreshes across tabs, and a `BroadcastChannel` signs them in and out together.
- **The open question.** The cookie endpoints (`refresh`, `logout`) used to require a JSON body (a 415 otherwise). That forced a CORS preflight, which the API refuses (no CORS, [ADR 004](docs/adr/004-one-origin-no-cors.md)), so a forged form POST never reached them. `SameSite=Strict` already stops cross-site requests. The check only adds protection against same-site, cross-origin pages (a sibling subdomain) and clients that ignore `SameSite`. When bringing the cookie back, decide whether to rely on `SameSite=Strict` alone, bring the JSON check back, or check `Origin`/`Sec-Fetch-Site`.

To decide: when a project needs logout that ends a session, sign-out everywhere, or a token out of reach of page scripts. Bringing it back reverses ADR 013 (a new ADR), with a migration for `user_session` and `token_version`.

## An OpenAPI description generated from the code

The swagger-php attributes, `bin/yii openapi/export`, `openapi/openapi.json`, the reference at `/api/docs` and the frontend's generated types (`api-types.ts`, `ApiSchema<'...'>`) were removed ([ADR 010](docs/adr/010-snake-case-json-and-hand-written-types.md)). The attributes repeated what the code already says, at greater length than the actions, and no Yii 2 tool infers a description from the code: Yii's OpenAPI packages are swagger-php underneath, and yii2-apidoc documents PHP classes, not HTTP endpoints. For now the frontend's types are written by hand.

The idea: a console command (`bin/yii openapi/export`, say) that builds the description from what the code already holds, so an endpoint needs at most a docblock:

- **Paths and methods** from `config/routes.php`: the explicit rules, and each `yii\rest\UrlRule`'s REST verbs for an `ActiveController`.
- **Response shapes** from the model: column types from the table schema (`getTableSchema()`, nullability included), the names in `fields()` and `extraFields()` (`?expand=`), and enums from the `@property` tags or the native enum a column casts to. A field `fields()` builds with a closure needs its type from the closure's return type or a docblock.
- **Request shapes** from the model's rules for the action's scenario (`required`, `string` with `max`, `email`, `in`/enum, `boolean`, `integer`), or from a request model's typed public properties.
- **Error responses** from what the code says: 401 unless the action is in `$noAuthActions`, 403 when a permission applies (`$resource`, `AccessControl`), 404 for an action that loads a record, 409 when the model's `optimisticLock()` returns a column, 422 when the action validates input, and anything in `@throws` (mapped through the exception's status, an `ErrorCode` for its code).
- **Summaries and descriptions** from the action's docblock, written for API readers.
- **Lists** in the API's page shape (`items`, `_links`, `_meta`), with `page`, `limit`, `sort`, `fields`, `q` and the search model's filters as query parameters.

To decide: whether it's worth it against hand-written types (how many endpoints the projects built on the template have), how much it reads by reflection at run time against static analysis (PHPStan's or nikic/php-parser's, which can see closures' return types), and whether to bring back the committed `openapi.json` with a drift check, the generated frontend types and `/api/docs`.

## Typed request models and values of the wrong type

Request models type their properties (`UserRequest`: `?string $name`, `?array $roles`). Yii's `load()` assigns before it validates, so a value of the wrong type (`{"roles": "admin"}`, `{"name": ["x"]}`) throws a `TypeError` in `Model::setAttributes()`: a 500, where invalid input should be a 422 (AGENTS.md §2). `UsersTest::testRolesMustBeAListOfKnownRoles` fails on its `'admin'` case for this reason.

Options:

- `Controller::validate()` assigns each safe attribute itself and turns a `TypeError` into Yii's `{attribute} is invalid.` on that field. The assignment would then be strict (`Controller.php` declares `strict_types`), so `123` for a string property becomes a 422 too, where `load()` coerces it to `"123"`.
- Request models go back to `mixed` properties, as they were, and the rules check the types.
- A 500 is accepted, and the test changed to expect it.

To decide: which one, then make `testRolesMustBeAListOfKnownRoles` pass again.

## Efficient lists: narrowed selects and eager loading from `fields` and `expand`

In Yii 2's REST API, `fields` and `expand` only decide what the serializer puts in the JSON; they are not database instructions. Left alone, a list runs `SELECT *` (`?fields=id,name` still reads every column and drops the rest in PHP, which matters for wide text or jsonb rows), and loads each expanded relation lazily, one query per row: `?expand=tags` on a page of 100 rows costs 1 + 100 queries, where `with()` makes it 2 (one per relation path, not per row).

`SearchModel` used to do both for every list: it selected the requested `fields` that were columns, plus the primary key, eager-loaded the root of each `expand` name that was a relation, and rejected unknown names with a 422. That was removed because serializer fields aren't columns, and guessing one from the other gets lists wrong:

- **Fields computed from other columns** come back wrong when the columns they read aren't selected.
- **Belongs-to relations** need their link column: `?fields=id&expand=owner` without `owner_id` loads no owner.
- **Nested paths** (`expand=lines.product`) were only eager-loaded at the root.
- **Extras that aren't relations**, such as `User`'s `roles` and `permissions` (one auth-manager call per user), can't be helped by `with()`.
- **The serializer's syntax**: `fields=id,tags.label&expand=tags` is valid for Yii, and the check rejected it.

Now each search model extends the thin `SearchModel` (`q`, loading and validation) and builds its own query in `query()`, with the `with()` its list needs, always. Lists read every column; unknown `fields`/`expand` names are ignored, as Yii does.

The design to bring back when a list needs it:

- **Layers.** The search model parses and validates the query string. `ActiveQuery` builds the SQL with scopes. `ActiveRecord` describes attributes, relations, `fields()`/`extraFields()` and computed values. The serializer builds the JSON. The query layer optimizes for what the serializer will need, without becoming the serializer.
- **Scopes** on per-model query classes (Yii's pattern), qualified with the query's real alias: `selectFields($fields, $expand)` (the primary key, the requested columns, each expanded relation's local link columns, and the columns each computed field declares), and `withExpand($expand, $map)` (each search maps expand names to `with()` paths, nested ones kept and checked segment by segment, so only what the request names is loaded).
- **Fields that aren't columns.** Plain attributes can be found from `getTableSchema()`; a computed field needs a small declared map of what it reads. `fields=*` means no narrowing.
- **Extras that aren't relations** need a per-list load: a correlated subquery in `addSelect()`, or one grouped query over the page's keys. A `limit()` inside an eager-loaded has-many limits the whole related query, not each parent's rows.
- **Pages.** A sort on a column that isn't unique needs `id` as a tie-breaker, or rows can move between pages. Exports and jobs use `batch()`/`each()` with `with()`, never `all()`. Keyset pagination if offset pages drift on large, busy lists.
- **Tests first.** A functional test that lists a full page with relations and asserts both the response and the query count, so a change to `fields()` or `extraFields()` can't bring back N+1 unnoticed.
- **References.** In the Yii 2 guide, [Active Record: lazy and eager loading](https://www.yiiframework.com/doc/guide/2.0/en/db-active-record#lazy-eager-loading) (with `select()`, `with()` needs the link columns) and [REST resources](https://www.yiiframework.com/doc/guide/2.0/en/rest-resources).

To decide: when a list's rows are wide, or its pages slow, enough to narrow the select; and whether unknown `fields`/`expand` names should be a 422 again.

## A stricter type for `ActiveController::$resource`

`ActiveController::$resource` is a `?BackedEnum`, so the app's controllers set a `Resource` case (`Resource::Users`) and the test endpoint `/api/test-items` its own `TestResource::TestItems`. The type accepts any backed enum: `Role::Admin` passes PHPStan, and only fails at run time as a 403, because nobody holds `admin:read`. It can't be `?Resource`: PHP enums are final, so the tests can't add a case or subclass it, and a `TestItems` case in `Resource` would put a test resource in production code and in `rbac/sync`.

Options:

- An interface that extends `BackedEnum` (`ResourceInterface`), implemented by `Resource` and `TestResource`, as the property's type. It is as strict as `?Resource`, and only enums can implement it: a class that tries gets "Non-enum class cannot implement interface UnitEnum" (checked on PHP 8.5).
- `?Resource`, with `TestItemsController` using `Resource::Users`. No new file, but the tests of `ActiveController` would grant `users:*` to reach `/api/test-items`, which ties the core tests to the users feature.
- Keep `?BackedEnum`. A wrong enum fails safe (a 403), and `PermissionTest` already checks that every `Permission` belongs to a `Resource`.

To decide: whether PHPStan catching a wrong enum is worth one more file, then update `ActiveController`, `UsersController`, `TestItemsController` and the docs that show `$resource` (`docs/adding-a-feature.md`, `.github/instructions/backend.instructions.md`).

## PHPStan and PhpStorm's inspections agree

PHPStan (level 8 with strict rules, `backend/phpstan.neon`) is what CI checks; PhpStorm's inspections are what the editor shows. They disagree, so following one clutters or breaks the other. Seen while tidying the backend:

- **Exceptions.** PhpStorm wants a `@throws` for every checked exception a method lets out, `InvalidConfigException` and `yii\db\Exception` from deep inside Yii included (`AuthController`, `UserService`). `phpstan.neon` has no exception rules, so nothing keeps those lists true.
- **Types PhpStorm can't read.** `Values::values()` carries `@return list<int|string>` for PhpStorm and `@phpstan-return list<value-of<self>>` for PHPStan; `User` gained `@property-read never $authKey`.
- **Nullability.** PhpStorm treats `optimisticLock()` as never null (Yii's returns `string|null`), so it called `CloneableBehavior`'s null check redundant.
- **Quick-fixes that change behaviour.** Inlining `ActiveRecord::now()` as a plain string made `updated_at` the time the model was built, not saved (`TimestampBehavior` calls `value` only when it's a closure, and `behaviors()` runs at `init()`). Neither tool caught it.
- **Style both accept.** `static` or `self` returns on a final class, `define()` or `const`, `getIsNewRecord()` or `isNewRecord`, aligned constructor parameters, member order. PHP-CS-Fixer and Rector allow either, so the code drifts with whoever last ran the quick-fixes.

Options:

- A committed inspection profile (`.idea/` is ignored now, so it needs an exception in `.gitignore`) that turns off what PHPStan already covers or contradicts, with PhpStorm's PHPStan integration so the editor shows PHPStan's own errors.
- PHPStan's checked-exception rules, so CI checks `@throws` too, matched to PhpStorm's list of unchecked exceptions.
- The style choices pinned in PHP-CS-Fixer or Rector rules, or in `docs/php-conventions.md`, so one answer wins.

To decide: which inspections to keep, whether to commit an IDE-specific profile (the template is also used from VS Code and Cursor), and whether `@throws` is checked or dropped; then make `composer check` and a clean PhpStorm inspection run over `backend/` agree.
