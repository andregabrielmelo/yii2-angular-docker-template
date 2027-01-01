# 005. One Yii application in the pds/skeleton layout: `src/` holds `core/`, `domain/<feature>/`, `modules/v1/`

Status: Accepted (2026-12-31)

## Context

The backend began with yii2-app-advanced's `api/`, `console/` and `common/`. That layout suits several Yii web applications sharing models. Here the only web application is the API, since the frontend is Angular, so the split cost three config trees and three namespaces for nothing.

Three later layouts didn't hold up either:

- Everything that isn't web code went in `core/`, in folders by kind (`core/models/`, `core/services/`). That mixed the features' rules with the Yii extensions every project shares, and a project's `core/` could no longer be compared with the template's.
- Models went inside `modules/v1/`. Services and commands then imported from a versioned web module, and a `v2` module would have had to import `v1`'s models. Yii's guide keeps shared models out of version modules for this reason.
- Yii's basic template put ten folders at the backend's root (`commands/`, `controllers/`, `core/`, `domain/`, `modules/`, `migrations/`, `mail/`, `web/`...), beside `yii`, `GlobalFunctions.php`, PHPStan's helpers and the tool configs. Every tool listed the folders again (six PSR-4 entries, PHPStan, Rector, PHP-CS-Fixer, PHPMD, PHPUnit, nine `COPY` lines in the Dockerfile), and classes, templates and tooling sat side by side.

[pds/skeleton](https://github.com/php-pds/skeleton) names the root folders of a PHP package (`bin/`, `config/`, `docs/`, `public/`, `resources/`, `src/`, `tests/`), allows others, and leaves their insides alone. It's a filesystem convention, not an architecture, so the layers below stay as they were.

## Decision

- **One application** in the `app\` namespace, its root folders named as pds/skeleton names them:

  | Folder | Holds |
  | --- | --- |
  | `src/` | every application class, `"app\\": "src/"` in Composer's PSR-4 map, and `GlobalFunctions.php` (`autoload.files`) |
  | `config/` | `common.php` (what both entry points share), `web.php`, `console.php`, `params.php`, `routes.php` |
  | `public/` | the web server's document root, and the only folder it serves: `index.php` and Yii's `assets/` |
  | `bin/` | `yii`, the console entry point |
  | `resources/` | what the app or its generators read that isn't a class: `mail/`, `messages/pt-BR/`, `templates/migration/`, `templates/gii/model/` |
  | `tests/` | the suites and their infrastructure: `bootstrap.php`, `config.php` (the test app), `bin/yii` (the test database's console), `Support/` |
  | `tools/` | development tooling: `CodeStyle/` (a PHP-CS-Fixer fixer), `phpstan/` (`bootstrap.php`, and `config.php`, the types yii2-extensions/phpstan gives `Yii::$app`'s components, `params` and models' behaviors) |

  `docker/` (the images), `runtime/` (writable state) and `vendor/` (Composer's) stay at the root too. The tools' own configs (`composer.json`, `phpstan.neon`, `rector.php`...) stay at the root, where the tools look for them.
- **Aliases have one meaning each.** `@app` is `src/`, never the backend folder: Yii turns namespaces into paths through it (namespaced migrations, `bin/yii help`, Gii's output), so `config/web.php` and `config/console.php` set `basePath` to `src/`. Yii would derive `@vendor` and `@runtime` from that, so `config/common.php` sets `vendorPath` and `runtimePath` to the root's `vendor/` and `runtime/`. `@resources` is `resources/`. `@webroot` is `public/`, which Yii takes from the entry script. `runtime/` is outside `src/` and never committed.
- **`bin/yii` is the console**; `tests/bin/yii` only migrates and syncs the test database for `composer test`. `public/index.php` adds `config/web.php` to `config/common.php`, `bin/yii` adds `config/console.php`, and the tests use `tests/config.php`, which only the tests read.
- **`tests/` and `tools/` are never application code**: they're in `autoload-dev`, and the production image copies `bin`, `config`, `public`, `resources` and `src` only.
- **PHPStan's files are tooling.** `tools/phpstan/config.php` describes the app's types for yii2-extensions/phpstan ([007](007-php-conventions.md)); it isn't the app's configuration, so it lives in `tools/`, not `config/`, and stays out of the production image.
- **`src/core/`** is the framework layer: what extends Yii (`auth/`, `base/`, `behaviors/`, `db/`, `rest/`, `web/`...). It knows no feature.
- **`src/domain/<feature>/`** holds a feature's code, split by kind into `models/`, `queries/`, `services/` ([006](006-services-behind-interfaces.md)), `enums/`, `exceptions/` and `components/`. A feature only has the folders it needs, and the namespace follows the folder (`app\domain\users\models\User`). `Role`, `Permission` and `Resource` live in `users/enums/`.
- **`src/modules/v1/<feature>/`** holds the endpoints: `controllers/`, `requests/`, `searches/`. The controllers are listed in `v1\Module::$controllerMap` ([009](009-versioned-urls.md)). `src/controllers/` has the API's own (`site`), `src/commands/` the console's, `src/migrations/` the namespaced migrations.
- **Dependencies go one way.** `modules/` and `commands/` use `domain/`, which uses `core/`. One feature may use another. PHPStan's `disallowedNamespaces` (`phpstan.neon`) fails `composer check` when `core/` names a domain class or `domain/` uses `modules/`. Code under `core/` and `domain/` also runs in the console, so it never reaches for `request`, `response` or the signed-in `user`: controllers pass those in.
- Gii takes the feature's namespaces: `--ns='app\domain\<feature>\models' --queryNs='app\domain\<feature>\queries'`, and writes to `src/domain/<feature>/` through `@app`.

## Consequences

- A business rule is in `src/domain/<feature>/`, an extension of Yii in `src/core/`, and a project's `core/` can be compared with the template's.
- Each tool and the Dockerfile name `src/` once: a new folder under it needs no config change.
- Only `public/` is served, so the code, the configuration and Composer's files can't be fetched by URL.
- The console is `bin/yii` (`docker compose exec api bin/yii migrate`), not `./yii`.
- Code that wants a root folder can't take it from `@app`: it uses `@vendor`, `@runtime`, `@resources`, or a path from the file (`dirname(__DIR__)`).
- Classes of one feature import each other across kinds (`User` imports `queries\UserActiveQuery`). PHPStan checks classes named in code, not `Yii::$app->request`, so that rule stays in `AGENTS.md`.
