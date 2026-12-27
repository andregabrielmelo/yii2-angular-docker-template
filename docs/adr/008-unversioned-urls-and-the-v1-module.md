# 008. Unversioned URLs; the endpoints in a `v1` module

Status: Accepted (2026-12-26)

## Context

A version in every URL (`/api/v1/users`) costs a prefix and a decision on every route, for a change that may never come. The template's main client is its own frontend, deployed with the API. Yet when an incompatible change does come, its code needs somewhere to live beside the old one.

## Decision

- Routes have no version: `/api/users`, `/api/auth/login`. `config/routes.php` lists every route explicitly.
- The controllers live in one module, `modules/v1/` ([002](002-one-yii-application.md)), and the routes point at `v1/<controller>/<action>`. The module is the unit a new version would copy.
- When an endpoint needs an incompatible change that existing clients can't follow, its new version gets a `v2` module and a `v2` URL prefix of its own in `config/routes.php`, next to the old route.

## Consequences

- The frontend and the API change together, in one deploy; compatible changes (a new field, a new endpoint) need nothing.
- The module name says `v1` while the URLs say nothing. That is deliberate: the name is where the code sits, not a promise in the URL.
- A new controller is a file in `modules/v1/<feature>/controllers/`, an entry in `v1\Module::$controllerMap`, and its routes.
