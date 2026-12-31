# 009. Unversioned URLs; the endpoints in a `v1` module

Status: Accepted (2026-12-26)

## Context

A version in every URL (`/api/v1/users`) costs a prefix on every route, for a change that may never come. The template's main client is its own frontend, deployed with the API. Yet when an incompatible change does come, its code needs somewhere to live beside the old one.

## Decision

- Routes have no version: `/api/users`, `/api/auth/login`. `config/routes.php` lists every route explicitly, and a URL that matches no rule is a 404.
- The controllers live in one module, `modules/v1/` ([005](005-backend-layout.md)), and the routes point at `v1/<controller>/<action>`. The module is the unit a new version would copy.
- An incompatible change gets a `v2` module and a `v2` URL prefix of its own, next to the old route. Compatible changes (a new field, endpoint or optional parameter) need nothing.

## Consequences

- The frontend and the API change together, in one deploy.
- The module says `v1` while the URLs say nothing: the name is where the code sits, not a promise in the URL.
- A new controller is a file in `modules/v1/<feature>/controllers/`, an entry in `v1\Module::$controllerMap`, and its routes.
