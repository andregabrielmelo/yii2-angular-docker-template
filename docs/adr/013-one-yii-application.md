# 013. One Yii application, with a web and a console entry point

Status: Accepted (2026-12-24). The `domain/<feature>/` folder is superseded by [ADR 018](018-models-enums-and-services-in-core.md).

## Context

The backend started with yii2-app-advanced's layout: `api/` (the web application), `console/` (`./yii`) and `common/` (what both share). That layout exists for projects with several Yii web applications, such as its own `frontend/` and `backend/`, that share models. Here the only web application is the API, since the frontend is Angular. So the split bought little and cost a lot: three config trees merged at runtime, three namespaces (`api\`, `common\`, `console\`) and their aliases, and two places to look for most classes.

## Decision

The backend is one application in the `app\` namespace, laid out like Yii's basic template: `config/`, `controllers/`, `modules/<feature>/`, `domain/<feature>/`, `core/`, `commands/`, `migrations/`, `mail/`, `web/`, `runtime/`, `tests/`. `config/common.php` holds what both entry points share. `web/index.php` merges it with `config/web.php`, and `yii` merges it with `config/console.php`.

## Consequences

- One namespace and one alias (`@app`). Composer maps each top-level folder of the code explicitly, so autoloading never scans `vendor/` or `runtime/`.
- No folder boundary stops console code from using web-only classes. The rule moves to AGENTS.md: `domain/` and `core/` never reach for `request`, `response` or the signed-in `user`.
- A second Yii web application would need its own entry point and config file, and probably this split back. That isn't expected: admin screens belong in the Angular app.
- Version 0.2.0 renamed every class. Databases migrated before then record the migrations under `console\migrations\`; the changelog gives the one statement that renames them.
