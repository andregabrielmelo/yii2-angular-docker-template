# 005. One Yii application: `core/` and `modules/v1/`

Status: Accepted (2026-12-26)

## Context

The backend began with yii2-app-advanced's `api/`, `console/` and `common/`. That layout suits several Yii web applications sharing models. Here the only web application is the API, since the frontend is Angular, so the split cost three config trees and three namespaces for nothing.

## Decision

- **One application** in the `app\` namespace, laid out like Yii's basic template: `config/`, `controllers/`, `modules/`, `core/`, `commands/`, `migrations/`, `mail/`, `web/`, `tests/`. `config/common.php` holds what both entry points share. `web/index.php` adds `config/web.php`, `yii` adds `config/console.php`, and the tests use `tests/_config/test.php`.
- **`core/`** holds everything that isn't web code, in a folder named for its kind: `models/`, `enums/`, `services/` ([006](006-services-behind-interfaces.md)), or a more specific one when it exists (`auth/`, `behaviors/`, `exceptions/`). Gii writes models to `app\core\models`.
- **`modules/v1/<feature>/`** holds the endpoints: `controllers/`, `requests/`, `searches/`. The controllers are listed in `v1\Module::$controllerMap` ([009](009-urls-and-the-v1-module.md)).
- Code under `core/` also runs in the console, so it never reaches for `request`, `response` or the signed-in `user`: controllers pass those in.

## Consequences

- One namespace and one alias (`@app`). Composer maps each top-level folder explicitly, so autoloading never scans `vendor/` or `runtime/`.
- One place to look for any model, enum or service. A large project may want per-feature folders; nothing stops that, but it isn't the default.
- No folder boundary stops `core/` from using web-only classes, so the rule is in `AGENTS.md`.
