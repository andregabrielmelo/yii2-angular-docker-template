# 005. One Yii application: `core/`, `domain/<feature>/`, `modules/v1/`

Status: Accepted (2026-12-31)

## Context

The backend began with yii2-app-advanced's `api/`, `console/` and `common/`. That layout suits several Yii web applications sharing models. Here the only web application is the API, since the frontend is Angular, so the split cost three config trees and three namespaces for nothing.

Two later layouts didn't hold up either:

- Everything that isn't web code went in `core/`, in folders by kind (`core/models/`, `core/services/`). That mixed the features' rules with the Yii extensions every project shares, and a project's `core/` could no longer be compared with the template's.
- Models went inside `modules/v1/`. Services and commands then imported from a versioned web module, and a `v2` module would have had to import `v1`'s models. Yii's guide keeps shared models out of version modules for this reason.

## Decision

- **One application** in the `app\` namespace, laid out like Yii's basic template: `config/`, `controllers/`, `modules/`, `core/`, `domain/`, `commands/`, `migrations/`, `mail/`, `web/`, `tests/`. `config/common.php` holds what both entry points share. `web/index.php` adds `config/web.php`, `yii` adds `config/console.php`, and the tests use `tests/_config/test.php`.
- **`core/`** is the framework layer: what extends Yii (`auth/`, `base/`, `behaviors/`, `db/`, `rest/`, `web/`...). It knows no feature.
- **`domain/<feature>/`** holds a feature's code, split by kind into `models/`, `queries/`, `services/` ([006](006-services-behind-interfaces.md)), `enums/`, `exceptions/` and `components/`. A feature only has the folders it needs, and the namespace follows the folder (`app\domain\users\models\User`). `Role`, `Permission` and `Resource` live in `users/enums/`.
- **`modules/v1/<feature>/`** holds the endpoints: `controllers/`, `requests/`, `searches/`. The controllers are listed in `v1\Module::$controllerMap` ([009](009-versioned-urls.md)).
- **Dependencies go one way.** `modules/` and `commands/` use `domain/`, which uses `core/`. One feature may use another. PHPStan's `disallowedNamespaces` (`phpstan.neon`) fails `composer check` when `core/` names a domain class or `domain/` uses `modules/`. Code under `core/` and `domain/` also runs in the console, so it never reaches for `request`, `response` or the signed-in `user`: controllers pass those in.
- Gii takes the feature's namespaces: `--ns='app\domain\<feature>\models' --queryNs='app\domain\<feature>\queries'`.

## Consequences

- A business rule is in `domain/<feature>/`, an extension of Yii in `core/`, and a project's `core/` can be compared with the template's.
- Composer maps each top-level folder explicitly, so autoloading never scans `vendor/` or `runtime/`, and the production image copies each folder.
- Classes of one feature import each other across kinds (`User` imports `queries\UserActiveQuery`). PHPStan checks classes named in code, not `Yii::$app->request`, so that rule stays in `AGENTS.md`.
