# 009. Versioned URLs: the endpoints under `/api/v1`

Status: Accepted (2026-12-31)

## Context

The URLs once had no version (`/api/users`), on the grounds that the only client was the template's own frontend, deployed with the API, so a prefix promised nothing to anyone. The cost of leaving it out lands later: the day a second client arrives (a mobile app, an integration), every existing URL has to move. A prefix costs one path segment now, and the code already sat in a `v1` module.

## Decision

- The endpoints are under `/api/v1/` (`/api/v1/auth/login`, `/api/v1/users/{id}`). `config/routes.php` lists every route explicitly, and a URL that matches no rule is a 404.
- The health check stays at `/api/health-check`: it is a probe for the infrastructure, not part of the API.
- `modules/v1/` serves `/api/v1/` ([005](005-backend-layout.md)), and the routes point at `v1/<controller>/<action>`. An incompatible change gets a `v2` module and `api/v2/` rules beside the `v1` ones. Compatible changes (a new field, endpoint or optional parameter) stay in `v1`.

## Consequences

- The frontend's `API_BASE` is `api/v1`. Yii builds URLs from the rules (`Url::toRoute()`, the `Location` header, pagination links), so code never writes the prefix.
- The rules stay in the one `config/routes.php`: in Yii the first matching rule wins, and one file keeps that order visible. When a `v2` arrives, each version module can register its own rules at bootstrap (`BootstrapInterface`, `UrlManager::addRules()`). Rules aren't split per feature.
- nginx rate-limits `/api/v1/auth/` by path. A new version's auth routes need their own `location` block, and the smoke test checks the limit.
- A new controller is a file in `modules/v1/<feature>/controllers/`, an entry in `v1\Module::$controllerMap`, and its routes.
