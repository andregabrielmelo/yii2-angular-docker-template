# Yii2 + Angular Docker template

A starting point for new projects: an **Angular** single-page app and a **Yii2 REST API** on **PostgreSQL**, run locally and shipped with **Docker Compose**.

> **Status: under construction.** The plan, the decisions behind it and the build order are in [PLAN.md](PLAN.md). Phase 1 (this skeleton) is done; the API and the frontend come next.

## What runs today

| Service | What it is | Address |
| --- | --- | --- |
| `db` | PostgreSQL 18, with `app` and `app_test` databases | `localhost:5432` (user and password `app`) |
| `mailpit` | Catches outgoing email | SMTP `localhost:1025`, inbox at <http://localhost:8025> |

## Getting started

You need Docker with Compose v2.

```bash
cp .env.example .env   # optional: every value has a default
docker compose up -d
docker compose ps      # db should be "healthy"
```

If another project already uses port 5432, 1025 or 8025, set `DB_PORT`, `MAILPIT_SMTP_PORT` or `MAILPIT_UI_PORT` in `.env`.

The database is created on the first start, from `docker/postgres/initdb/`. To start over with an empty one:

```bash
docker compose down --volumes
```

## Contributing

The branching model (Gitflow) and the commit format (Conventional Commits) are described in [CLAUDE.md](CLAUDE.md#git-workflow).

## License

[MIT](LICENSE)
