# Yii2 + Angular Docker template

A starting point for new projects: an **Angular** single-page app and a **Yii2 REST API** on **PostgreSQL**, run locally and shipped with **Docker Compose**.

> **Status: under construction.** The plan, the decisions behind it and the build order are in [PLAN.md](PLAN.md). Phases 1 to 7 are done: the repository and Docker setup, the Yii2 API with its core layer (errors, logging, CRUD base classes), auth and users (JWT sign-in, refresh tokens, email confirmation, password reset, roles and permissions, the users admin), the OpenAPI description, the Angular app (sign-in and the account pages, your profile, the users admin), the production images with their Compose file, and CI. The docs and the rename script come next.

## What runs today

| Service | What it is | Address |
| --- | --- | --- |
| `frontend` | The Angular dev server; passes `/api` to nginx | <http://localhost:4200>. Sign in as `admin@example.com` / `admin12345` |
| `nginx` + `api` | The Yii2 API (PHP 8.5, FPM) behind nginx | <http://localhost:8080/api/health-check>; API reference at <http://localhost:8080/api/docs>, debug panel at <http://localhost:8080/debug> |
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

The first start takes a little longer: the API container installs its Composer packages into `backend/vendor/`, applies the migrations, and creates the development admin (`ADMIN_EMAIL`, `ADMIN_PASSWORD`); the frontend container installs its npm packages (into a volume) and compiles the app. Then open <http://localhost:4200>. Emails (confirm your address, reset your password) arrive in Mailpit, with links back to the app.

```bash
curl -s -H 'Content-Type: application/json' -d '{"email":"admin@example.com","password":"admin12345"}' \
  http://localhost:8080/api/auth/login          # {"access_token": "...", "token_type": "Bearer", "expires_in": 900}
curl -s -H "Authorization: Bearer <access_token>" http://localhost:8080/api/users/me
```
[backend/README.md](backend/README.md) and [frontend/README.md](frontend/README.md) have each side's day-to-day commands.

If another project already uses port 4200, 8080, 5432, 1025 or 8025, set `FRONTEND_HOST_PORT`, `API_HOST_PORT`, `DB_HOST_PORT`, `MAILPIT_SMTP_PORT` or `MAILPIT_UI_PORT` in `.env`.

The database is created on the first start, from `docker/postgres/initdb/`. To start over with an empty one:

```bash
docker compose down --volumes
```

## Production

`deploy/compose.prod.yaml` runs the built app: nginx serving the Angular build and passing `/api` to PHP-FPM, a migration job, and PostgreSQL, configured from an env file (`deploy/env.template`). [deploy/README.md](deploy/README.md) walks through the first deploy, TLS, updates and backups. `scripts/smoke-test.sh` builds the images and checks the whole stack locally.

## Contributing

The branching model (Gitflow) and the commit format (Conventional Commits) are described in [CLAUDE.md](CLAUDE.md#git-workflow). GitHub Actions check every PR: the backend and frontend suites, a smoke test of the production images, the branch and commit conventions, a secret scan and CodeQL; merges to `main` push the images to GitHub's registry. [.github/workflows/README.md](.github/workflows/README.md) describes each workflow and the checks to require.

## License

[MIT](LICENSE)
