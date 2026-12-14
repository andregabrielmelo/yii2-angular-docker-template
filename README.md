# Yii2 + Angular Docker template

A starting point for new projects: an **Angular** single-page app and a **Yii2 REST API** on **PostgreSQL**, run locally and shipped with **Docker Compose**.

> **Status: under construction.** The plan, the decisions behind it and the build order are in [PLAN.md](PLAN.md). Phases 1 (repository skeleton), 2 (backend skeleton) and 3 (the API's core layer: errors, logging, CRUD base classes, tests) are done; auth and the frontend come next.

## What runs today

| Service | What it is | Address |
| --- | --- | --- |
| `nginx` + `api` | The Yii2 API (PHP 8.5, FPM) behind nginx | <http://localhost:8080/api/health-check>; debug panel at <http://localhost:8080/debug> |
| `db` | PostgreSQL 18, with `app` and `app_test` databases | `localhost:5432` (user and password `app`) |
| `mailpit` | Catches outgoing email | SMTP `localhost:1025`, inbox at <http://localhost:8025> |

## Getting started

You need Docker with Compose v2.

```bash
cp .env.example .env   # optional: every value has a default
docker compose up -d
docker compose ps      # db should be "healthy"
curl http://localhost:8080/api/health-check   # {"status":"ok","checks":{"db":"ok"}}
```

The first start takes a little longer: the API container installs its Composer packages into `backend/vendor/` and applies the migrations. [backend/README.md](backend/README.md) has the backend's day-to-day commands.

If another project already uses port 8080, 5432, 1025 or 8025, set `API_HOST_PORT`, `DB_HOST_PORT`, `MAILPIT_SMTP_PORT` or `MAILPIT_UI_PORT` in `.env`.

The database is created on the first start, from `docker/postgres/initdb/`. To start over with an empty one:

```bash
docker compose down --volumes
```

## Contributing

The branching model (Gitflow) and the commit format (Conventional Commits) are described in [CLAUDE.md](CLAUDE.md#git-workflow).

## License

[MIT](LICENSE)
