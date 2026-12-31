# Usage

Every command, by task. Run them from the repository root. PHP, Composer and `bin/yii` run in the `api` container; Node in `frontend` (or on your machine with Node 24).

## The development stack

```bash
cp .env.example .env              # optional: every value has a default
docker compose up -d              # db, mailpit, api + nginx, frontend
docker compose ps                 # db "healthy", the rest "running"
docker compose logs -f api        # PHP-FPM's output; the app logs to backend/runtime/logs/
docker compose restart api        # after changing compose.yaml or a PHP setting
docker compose down               # stop; data stays in the volumes
docker compose down --volumes     # stop and delete the database (and node_modules)
```

| Address | What |
| --- | --- |
| <http://localhost:4200> | The app (register an account; it starts empty) |
| <http://localhost:8080/debug> | Yii's debug panel |
| <http://localhost:8080/gii> | Gii |
| <http://localhost:8025> | Mailpit: the emails the API sent |
| `localhost:5432` | PostgreSQL (`app` / `app`; `app_test` for the tests) |

Another project on the same ports? Set `FRONTEND_HOST_PORT`, `API_HOST_PORT`, `DB_HOST_PORT`, `MAILPIT_SMTP_PORT`, `MAILPIT_UI_PORT` in `.env`.

## Backend

```bash
docker compose exec api composer check        # validate, normalize, PSR-4, code style, PHPStan (level 8), PHPMD, Rector, deps
docker compose exec api composer phpmd        # PHP Mess Detector alone (phpmd.xml)
docker compose exec api composer deps         # composer-require-checker and composer-unused alone
docker compose exec api composer normalize    # put composer.json in order
docker compose exec api composer psr4         # PSR-4 alone: every class's namespace and file match its folder
docker compose exec api composer test         # migrate the test database (tests/bin/yii), run Unit and Functional
docker compose exec api vendor/bin/phpunit --filter UsersTest                    # one class
docker compose exec api vendor/bin/phpunit --filter 'UsersTest::testMeNeedsASignedInUser'   # one test
docker compose exec api vendor/bin/phpunit --testsuite Unit                       # one suite
docker compose exec api composer cs:fix       # fix code style
docker compose exec api composer rector:fix   # apply Rector's changes
docker compose exec api composer audit        # known vulnerabilities in the packages
docker compose exec api composer require vendor/package   # add a package
```

### Database and code generation

```bash
docker compose exec api bin/yii migrate/create 'app\migrations\CreatePostTable' # a table with the core columns
docker compose exec api bin/yii migrate/create 'app\migrations\AddSlugToPost'   # any other change
docker compose exec api bin/yii migrate       # apply (also on container start)
docker compose exec api bin/yii migrate/down 1  # undo the last one
docker compose exec api bin/yii gii/model --tableName=post --modelClass=Post --ns='app\domain\posts\models' --queryNs='app\domain\posts\queries'
docker compose exec db psql -U app app        # a psql shell (app_test: the test database)
```

### Users and permissions

```bash
docker compose exec api bin/yii rbac/sync     # write the Role and Permission enums to the RBAC tables (also on start)
docker compose exec api bin/yii user/assign-role you@example.com admin # give a user a role
```

### Debugging

Xdebug is installed and off. `XDEBUG_MODE=debug` in `.env`, then `docker compose up -d api`; it connects to your IDE at `host.docker.internal:9003` (Xdebug's default port) on every request. In the IDE, map the server path `/app` to `backend/`.

## Frontend

```bash
docker compose exec frontend npm test             # Vitest, once
docker compose exec frontend npm run lint         # ESLint, theme tokens, folder structure
docker compose exec frontend npm run format       # Prettier (format:check only checks)
docker compose exec frontend npm run build        # the production build
docker compose exec frontend npx ng g @spartan-ng/cli:ui dialog   # add a Spartan component to shared/ui
docker compose exec frontend npm install some-package             # add a package
```

The dev server reloads on save. `node_modules` lives in a volume; the container reinstalls on start when `package-lock.json` has changed.

## Production

```bash
scripts/smoke-test.sh                 # build the production images, start them with throwaway secrets, check, remove
scripts/smoke-test.sh --keep          # ...and leave them running at http://localhost:18090
docker compose -f deploy/compose.prod.yaml build    # just build the images
```

Deploying, TLS, updates and backups: [deploy/README.md](deploy/README.md).

## Before you push

What CI runs ([.github/workflows/README.md](.github/workflows/README.md)). To have Git check the code style of the staged PHP files on every commit, turn on the repository's hook once per clone: `git config core.hooksPath .githooks` ([ADR 020](docs/adr/020-opt-in-pre-commit-hook.md)).

```bash
docker compose exec api composer check
docker compose exec api composer test
docker compose exec frontend npm run format:check
docker compose exec frontend npm run lint
docker compose exec frontend npm test
docker compose exec frontend npm run build
scripts/smoke-test.sh                 # when you changed a Dockerfile, deploy/ or nginx
```
