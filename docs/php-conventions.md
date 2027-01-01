# PHP and Yii 2 conventions

How the backend's PHP is written, on top of the rules in [`AGENTS.md`](../AGENTS.md) (strict types, `final`, enums, `Yii::$app->db`, exceptions, `Yii::t`). The sources are [PHP: The Right Way](https://phptherightway.com/) (its [Code Style Guide](https://phptherightway.com/#code_style_guide) above all), the PHP-FIG standards ([PSR-1](https://www.php-fig.org/psr/psr-1/), [PSR-4](https://www.php-fig.org/psr/psr-4/), [PSR-12](https://www.php-fig.org/psr/psr-12/) and [PER Coding Style](https://www.php-fig.org/per/coding-style/), which replaces PSR-12), [Clean Code PHP](https://github.com/jupeter/clean-code-php), the [Yii 2.0 guide](https://www.yiiframework.com/doc/guide/2.0/en) and its [API reference](https://www.yiiframework.com/doc/api/2.0), the [PHP manual](https://www.php.net/manual/en/) and [Php Inspections (EA Extended)](https://github.com/kalessil/phpinspectionsea/tree/master/docs); [Stack and references](references.md) lists the rest of the stack's docs. [ADR 007](adr/007-php-conventions.md) records why.

**(tool)** marks a rule that `composer check` enforces: PHP-CS-Fixer fixes it (`composer cs:fix`), or PHPStan or PHPMD reports it. The other rules are up to the author and the review.

## S. Standards

The code follows the PHP-FIG standards, as [PHP: The Right Way](https://phptherightway.com/#code_style_guide) recommends. That way it reads like the packages it runs with. Each standard is enforced here as follows:

| Standard | What it covers | How it's enforced |
| --- | --- | --- |
| [PSR-1](https://www.php-fig.org/psr/psr-1/) | `<?php` tags and UTF-8; StudlyCaps classes, camelCase methods, UPPER_CASE constants; a file declares symbols *or* has side effects, not both | PHP-CS-Fixer (`@PER-CS` includes `@PSR1`); PHPMD's `CamelCaseClassName`, `CamelCaseMethodName` and `ConstantNamingConventions`; the side-effects rule by review (S1) |
| [PER Coding Style](https://www.php-fig.org/per/coding-style/) ([PSR-12](https://www.php-fig.org/psr/psr-12/)) | Layout: indentation, braces, spacing, `declare`, imports, keywords | PHP-CS-Fixer, `@PER-CS` and `@PER-CS:risky`. PER-CS replaces PSR-12 and includes it |
| [PSR-4](https://www.php-fig.org/psr/psr-4/) | One class per file; the namespace follows the folder and the class follows the file name (S2) | `composer psr4`, part of `composer check`: Composer fails on a class that doesn't match its path |

PHP_CodeSniffer, the PEAR and the Symfony standards aren't used: PHP-CS-Fixer and PHPMD already cover what they check ([ADR 007](adr/007-php-conventions.md)).

- **S1.** A file either declares symbols (a class, an enum, an interface, functions) or does something (an entry point like `public/index.php` or `bin/yii`, a config file that returns an array). Never both: loading a class must not change any state.
- **S2.** One class, interface, trait or enum per file. The file is named after it, in the folder its namespace names (`app\domain\users\models\User` is `src/domain/users/models/User.php`, under the one PSR-4 entry `"app\\": "src/"`).
- **S3.** Yii's exceptions to the naming rules, which PSR-1 and PSR-4 allow or which `phpmd.xml` lists: lowercase namespaces (`app\commands`, `yii\web`); snake_case properties on request models, which are the JSON's field names ([ADR 010](adr/010-snake-case-json-and-hand-written-types.md)); enum cases in PascalCase (`Role::Admin`), as in the PHP manual.
- **S4.** English for everything in the code: class, method, variable and file names, comments, log messages and commit messages. Text a user reads is English source text in `Yii::t()`, with its pt-BR translation ([ADR 012](adr/012-english-and-pt-br.md)).

## A. Imports and strings

### A1. Imports, not qualified names (tool)

Import every class with `use` and write its short name. Call global functions and constants plainly: no `use function`, no `use const`, no leading `\`. PHP finds them without help. Code has no namespace paths.

```php
use yii\db\Query;

$query = new Query();                              // not new \yii\db\Query()
if (is_string($value)) {                           // not \is_string($value), nor `use function is_string;`
```

When a short name clashes, import it with an alias instead of qualifying it. A base class you extend is `Yii<Name>` (`use yii\rest\Controller as YiiController;`), and other clashes get a name that says what they are (`use yii\web\User as WebUser;`).

PHP-CS-Fixer's own rules do this together: `global_namespace_import` (classes imported, functions and constants not), `native_function_invocation` and `native_constant_invocation` (`strict`, so no `\`), and `no_unused_imports`. They settle over two runs (the first turns an imported `strlen()` into `\strlen()`, the second drops the `\`), so `composer cs:fix` and the editing hook run the fixer twice.

### A2. No unneeded braces in interpolated strings (tool)

Write `"$name"` and `"$user->email"`, not `"{$name}"`. Use braces only when the plain form would read something else:

```php
"removed role $name"            // a variable
"/api/v1/users/$user->id"          // one property
"{$row['id']}"                  // array access
"{$order->customer->name}"      // a chain
"{$item->label()}"              // a call
"PT{$seconds}S", "{$count}th"   // a name character right after
```

Never write `"${name}"` (deprecated since PHP 8.2). `App/no_unneeded_string_braces` ([`backend/tools/CodeStyle/`](../backend/tools/CodeStyle/NoUnneededStringBracesFixer.php)) removes the braces that change nothing. It is the template's one custom fixer, because no built-in rule does this: `explicit_string_variable` adds braces, and `simple_to_complex_string_variable` only rewrites `"${name}"`.

## B. PHP

### Code shape

- **B1.** `&&` and `||`, never `and` and `or`: `$x = true and false` assigns `true`. (tool)
- **B2.** Guard clauses: no `else` after a `return`, `throw`, `continue` or `break`. (tool)
- **B3.** Return the condition itself, not `if (c) { return true; } return false;` or `c ? true : false`. (tool)
- **B4.** `match` instead of `switch` when you're mapping a value to a result. It compares strictly and doesn't fall through.
- **B5.** `foreach`, not `for` with an index, over an array. Destructure (`[$id, $name] = $pair;`) instead of reading `$pair[0]` and `$pair[1]`.
- **B6.** `isset($a, $b)`, not `isset($a) && isset($b)`, and one `unset()` for several variables. (tool)
- **B7.** Members are `private` unless something outside needs them. Use `protected` only in classes meant to be extended. Values that don't change are `readonly`, set through promoted constructor parameters.
- **B8.** Don't redeclare a parent's property, and don't list an interface the parent already implements.
- **B9.** Conditions are booleans: `if ($items !== [])`, `if ($name !== null)`, not `if ($items)` or `empty($x)`. (tool: phpstan-strict-rules)

### Arrays, strings and performance

- **B10.** Never call `array_merge` in a loop. Collect the arrays, then merge once with `array_merge(...$parts)`, or use `[...$a, ...$b]`.
- **B11.** Avoid `foreach` by reference. If you need one, `unset($value)` right after the loop, or the last element gets overwritten later.
- **B12.** `str_starts_with`, `str_contains` and `str_ends_with`, not `strpos(...) === 0`. (tool) Check for an empty string with `=== ''`.
- **B13.** The `mb_*` functions for text people write (names, length limits). `strlen`, `substr` and the like count bytes, and they split accented characters.
- **B14.** Always pass the delimiter to `preg_quote()`. Use a string function instead of a regex when one does the job.
- **B15.** No alias functions (`sizeof`, `join`, `chop`). (tool)

### Errors

- **B16.** Never silence errors with `@`. Check the return value and throw.
- **B17.** Throw the most specific exception you can (the project's, Yii's, or SPL's `InvalidArgumentException`, `LogicException` and `RuntimeException`), never a bare `Exception`. Catch only what you can handle, and never leave a `catch` empty. (tool: phpmd, `EmptyCatchBlock`)
- **B18.** Keep `try` blocks small: only the statements that throw what you catch.
- **B19.** No debug leftovers: `var_dump`, `print_r`, `var_export`, `phpinfo`. (tool: phpstan-disallowed-calls) Web code never calls `exit` or `die`.

### Dates

- **B20.** `DateTimeImmutable`. Times are stored as `timestamptz` and sent as ISO 8601 (each model's `fields()`, through `DateHelper::datetimeToIso8601()`). Do date arithmetic with `modify()` or `DateInterval`, never by adding `86400` seconds, which breaks on DST changes.

### Security

- **B21.** Never `unserialize()` data. Use `Json::decode()`. (tool)
- **B22.** Get random values from `random_int()`, `random_bytes()` or `OpaqueToken`. Never `rand`, `mt_rand`, `uniqid` or `lcg_value`. (tool)
- **B23.** Passwords go through Yii's `Security` (`generatePasswordHash()` and `validatePassword()`, which use bcrypt). Never use `md5`, `sha1` or a plain hash for anything that has to stay secret, and compare secrets with `hash_equals()`. (tool: `md5` and `sha1`)
- **B24.** Never turn off TLS verification (`CURLOPT_SSL_VERIFYPEER`, `verify => false`).
- **B25.** Pass shell arguments through `escapeshellarg()`, and don't run commands (`exec`, `shell_exec`, `system`, `passthru`, `proc_open`) unless there's no other way. (tool) Never build a file path from input without an allowlist or `basename()`.
- **B26.** Require every package you use in `composer.json`, even one that already arrives as another package's dependency. Dev-only packages go in `require-dev`. The production image installs without them.

### Dependencies

- **B27.** A service is a plain `final readonly` class, not a `Component`, and implements a `<Name>ServiceInterface`. It gets every component and setting it needs through its constructor, never from `Yii::$app->...` or `Yii::$container->get()` halfway through a method. Hidden dependencies are hard to test ([ADR 006](adr/006-services-behind-interfaces.md)).

## C. Yii 2

### Active Record and queries

- **C1.** Never pass request data straight to `findOne()`, `findAll()` or `where()`. An array from the query string turns into conditions on any column. Cast it, or key it yourself:

  ```php
  User::findOne((int) $id);                  // or ['id' => $id]
  User::findOne(Yii::$app->request->get());  // never
  ```

- **C2.** Write conditions in hash format (`['status' => $status]`) or operator format (`['>', 'created_at', $since]`), which bind their values. A string condition binds every value (`->where('lower(email) = :email', [':email' => $email])`). Never interpolate a value into SQL.
- **C3.** Never take a column name from the request without an allowlist: Yii doesn't escape column names. Sorting, `fields` and filters go through `SearchModel`, which checks them.
- **C4.** Load relations eagerly on lists: `with()` to load them, `joinWith()` to filter or sort by them. If you narrow `select()`, keep the foreign key in it, or the relation comes back empty.
- **C5.** Check whether a row exists with `exists()`, not `count() > 0` or `one() !== null`.
- **C6.** Go over large sets with `each()` or `batch()`, in console commands especially. Change counters with `updateCounters()`, which doesn't lose concurrent updates.
- **C7.** Writes to more than one row or table go in one transaction: `$db->transaction(fn () => ...)`.
- **C8.** Check what `save()` returns. Call `save(false)` only right after a successful `validate()`, or when the code set every attribute itself, and say why in a comment.

### Models and output

- **C9.** `fields()` lists exactly what a client sees and never includes hashes, tokens or keys (`User::fields()` drops `password_hash`). Optional relations go in `extraFields()` (`?expand=`).
- **C10.** An attribute a client must never set (a role, a status, an owner) stays out of `rules()`, or is marked `!attribute` in `scenarios()`. The code assigns it.
- **C11.** Use a scenario only for a real variation of the same input. When a model collects many, move the input to request models in `modules/v1/<feature>/requests/`. An array of values in one is checked with Yii's `each` validator and a nested rule (`[['roles'], 'each', 'rule' => ['string']]`, `'rule' => ['in', 'range' => Role::values()]`), not a validator of your own.

### Components and logging

- **C12.** Log with a category: `Yii::info($message, __METHOD__)`. Never log request data or secrets ([`AGENTS.md`](../AGENTS.md#5-security)).
- **C13.** Bind each service's interface once, in `container.singletons` in `config/common.php`, with a factory closure that passes the constructor its components (`Yii::$app->jwt`) and its `env()` settings (read when the file loads, outside the closure). `UserServiceInterface` is the example. Inject the interface; don't `new` a service inside an action ([ADR 006](adr/006-services-behind-interfaces.md)).
- **C14.** Use Yii's helpers instead of writing your own: `ArrayHelper`, `Json` and `Html::encode`. `Json::encode()` and `Json::decode()` throw on bad input, where `json_encode()` and `json_decode()` without flags fail silently.

### From the Yii 2.0 Cookbook

The [cookbook](https://github.com/samdark/yii2-cookbook/tree/master/book)'s practices that fit a REST API and aren't above; the chapter is in brackets.

- **C15.** Validate a parent and its children together, `$model->validate()` and `Model::validateMultiple($children)`, so every error comes in one 422, and save them all in one transaction (C7) [working-with-multiple-records].
- **C16.** A model that writes other rows from `afterSave()` or `afterDelete()` does it inside a transaction: the model's `transactions()` (`[self::SCENARIO_DEFAULT => self::OP_ALL]`) or the caller's. Otherwise a failure leaves the first row saved and the others not [working-with-multiple-records].
- **C17.** GET and HEAD never change anything: a link, a prefetch or a crawler can call them. CSRF validation is off only because the API reads no cookie and every write carries a bearer token [csrf].
- **C18.** Actions return a model, a data provider or an array, and the response formatter writes the JSON. Never `echo` or `json_encode()` a body yourself, nor change `Yii::$app->response->format` [response-formats].
- **C19.** When an internal failure must reach the client, log its detail with `Yii::error($detail, __METHOD__)` and throw an HTTP exception with a message that's safe to show; never put the internal message (SQL, a path, a library's text) in it [logging-problems-and-solutions].
- **C20.** Scheduled and long work is a console command (`commands/`) run by a scheduler or a worker, never a URL called by cron [performance-cron].
- **C21.** The language comes from `Accept-Language`, matched against `params['languages']` by `ContentNegotiator` (which calls `Request::getPreferredLanguage()`) in `app\core\rest\Controller`. Don't set `Yii::$app->language` anywhere else ([ADR 012](adr/012-english-and-pt-br.md)) [i18n-selecting-application-language].
- **C22.** Keep the app stateless: no session (`enableSession` is off), and no files of its own beyond the logs. Anything several containers must share goes to a shared service (the database, or Redis for the cache: [ADR 016](adr/016-apcu-cache.md)) [scaling].
- **C23.** Cache with an array key (`[__METHOD__, $id]`) and a duration or a dependency (`TagDependency`, invalidated where the data changes); never assume a hit (`getOrSet()`). The cache is trusted storage: never put request data in it unvalidated [caching].

## D. Clean code

From [Clean Code PHP](https://github.com/jupeter/clean-code-php), only the rules not already above. PHPMD enforces the ones marked (tool) at its limits; below those limits they're up to review.

- **D1.** Names say what something is and can be read aloud: `$user`, `$expiresAt`, not `$u` or `$d`. Don't make the reader remember what a name stands for. (tool: `ShortVariable`, except Yii's `$id`, `$db` and `$q`)
- **D2.** No redundant context: a class's name already says what its members belong to, so `$user->email`, not `$user->userEmail`.
- **D3.** One word for one concept across the code: if finders are `find…()`, don't add `fetch…()` or `retrieve…()` for the same thing.
- **D4.** Few parameters: three at most, as a rule. More usually means a request model or a small value object should carry them. (tool: `ExcessiveParameterList` at 10)
- **D5.** No boolean flag parameters (`send(true)`): a flag means the function does two things, so write two functions. (tool: `BooleanArgumentFlag`)
- **D6.** A function does one thing at one level of detail, and its name says what that is. Split a long method into well-named private ones rather than commenting its parts. (tool: `CyclomaticComplexity` 10, `NPathComplexity` 200, `ExcessiveMethodLength`)
- **D7.** Put a condition with a meaning in a method named after it: `if ($user->isActive)` (`User::getIsActive()`), not `if ($user->status === UserStatus::Active->value && !$user->isDeleted)` at every call. Name it positively: `isActive`, not `isNotInactive`.
- **D8.** Don't branch on an object's type (`instanceof` chains, `match` on a class): put the behavior in the type, or in an enum's method (`Role::permissions()`).
- **D9.** Composition over inheritance. Extend Yii's and `core/`'s base classes, which are meant for it (B7); otherwise inject a collaborator (B27).
- **D10.** No dead or commented-out code: delete it, git keeps the history. (tool: PHPMD's unused code rules, Rector's dead code set)

## The tools

- `backend/.php-cs-fixer.dist.php`: `@PER-CS` and `@PER-CS:risky` (S), `@PHP8x5Migration`, the rules marked (tool) above, and the template's own `App/no_unneeded_string_braces` (A2). `composer cs:fix` runs it twice (A1).
- `composer psr4`: `composer dump-autoload --optimize --strict-psr --dry-run`, which fails when a class's namespace or file name doesn't match its PSR-4 folder (S2). It writes nothing.
- `.githooks/pre-commit` (opt-in: `git config core.hooksPath .githooks`): PHP-CS-Fixer `--dry-run` on the staged backend PHP files, in the `api` container, so a style error stops the commit instead of failing CI ([ADR 020](adr/020-opt-in-pre-commit-hook.md)).
- `backend/phpstan.neon`: level 8, phpstan-strict-rules (minus dynamic static calls, short ternaries and Yii's loose signatures), and phpstan-disallowed-calls (its dangerous, execution, insecure and loose lists, and `unserialize()`). A call that's genuinely needed gets `// @phpstan-ignore <identifier> (why)` on its line, or an `ignoreErrors` entry with a path.
- `backend/phpstan.neon` also loads phpstan-phpunit (PHPUnit's assertions and mocks: `assertSame()` with types that can't match is an error) and phpstan-deprecation-rules (a call to anything `@deprecated` in Yii, PHP or a package).
- `backend/phpmd.xml`: PHP Mess Detector's six rulesets (clean code, code size, controversial, design, naming, unused code), minus the rules that fight Yii (static `Yii::` calls, lowercase namespaces, `getIsX()` getters, snake_case request fields, long test names), each with the reason. It reports unused parameters, locals and private methods, complex methods (cyclomatic 10, NPath 200), big classes, empty `catch` blocks and superglobals. A method that implements an interface or overrides a parent gets `#[Override]`, which also tells PHPMD its unused parameters are the signature's. A finding that is by design gets `@SuppressWarnings("PHPMD.<Rule>")` in the doc comment with the reason (`env()` reads `$_ENV`, `UserService` holds one feature's flows); split a complex method rather than suppress it.
- `backend/rector.php`: the PHP version's sets, dead code, code quality, type declarations.
- `composer deps`: composer-require-checker (`composer-require-checker.json`) fails when the app uses a class, function or constant that no package or extension in `require` provides; require it, don't rely on a dependency's dependency. Its whitelist holds only what Yii defines at runtime (`YII_ENV_*`) and the development modules `config/common.php` loads under `YII_ENV_DEV` (Gii, the debug module). composer-unused (`composer-unused.php`) fails when a package in `require` is used nowhere; `ext-intl` and `ext-pdo_pgsql` are filtered, since the code reaches them only through Yii. Both also read `config/`, `public/index.php` and `bin/yii`.
- `composer normalize:check`: `composer.json` in ergebnis/composer-normalize's order and format; `composer normalize` fixes it.
