# 002. One Yii application: `core/` for what isn't web code, `modules/v1/` for the endpoints

Status: Accepted (2026-12-26)

## Context

The backend started with yii2-app-advanced's layout: `api/`, `console/` and `common/`. That layout exists for projects with several Yii web applications that share models; here the only web application is the API, since the frontend is Angular. The split cost three config trees merged at runtime, three namespaces and two places to look for most classes. A later `domain/<feature>/` folder for models and services had the same problem on a smaller scale: it held one feature whose classes the core already depended on, and finding a class meant knowing whether it counted as framework or feature.

## Decision

- The backend is one application in the `app\` namespace, laid out like Yii's basic template: `config/`, `controllers/`, `modules/`, `core/`, `commands/`, `migrations/`, `mail/`, `web/`, `runtime/`, `tests/`. `config/common.php` holds what both entry points share; `web/index.php` merges it with `config/web.php`, `yii` with `config/console.php`, and the tests use `config/test.php`.
- Code that isn't web code lives in `core/`, in a folder named for its kind: `core/models/`, `core/enums/`, `core/services/` ([003](003-services-behind-interfaces.md)). A more specific folder wins when one exists: `core/auth/`, `core/exceptions/`. Gii writes models to `app\core\models`.
- The endpoints live in one module, `modules/v1/`, with a folder per feature (`auth/`, `users/`) holding `controllers/`, `requests/` and `searches/`. `v1\Module::$controllerMap` lists the controllers, and `config/routes.php` points at them (`v1/users/...`). Why `v1` while the URLs have no version: [008](008-unversioned-urls-and-the-v1-module.md).

## Consequences

- One namespace and one alias (`@app`). Composer maps each top-level folder explicitly, so autoloading never scans `vendor/` or `runtime/`.
- One place to look for any model, enum or service. A large project may want per-feature folders back (`core/models/billing/`); nothing stops that, but it is not the default.
- No folder boundary stops console code from using web-only classes, so the rule is in AGENTS.md: nothing in `core/` reaches for `request`, `response` or the signed-in `user`.
- A second Yii web application would need its own entry point and config file. That isn't expected: admin screens belong in the Angular app.
