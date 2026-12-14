# Backend

The Yii2 REST API. It runs in Docker (`compose.yaml` at the repository root): PHP 8.5 FPM in the `api` container, behind `nginx` on <http://localhost:8080>. Every route lives under `/api`.

Run PHP, Composer and `./yii` **inside the `api` container**, so they use its PHP version and extensions:

```bash
docker compose exec api composer install
docker compose exec api composer check          # composer validate + code style + PHPStan + Rector (what CI runs)
docker compose exec api composer cs:fix         # fix code style (PHP-CS-Fixer, PER-CS)
docker compose exec api composer rector:fix     # apply Rector's changes
docker compose exec api ./yii migrate           # apply migrations (also done when the container starts)
docker compose exec api ./yii migrate/create 'console\migrations\CreatePostTable'
```

## Layout

| Folder | What goes there |
| --- | --- |
| `api/` | The web application: `config/` (`main.php`, `routes.php`), `controllers/`, later `modules/<feature>/`; `web/index.php` is its entry point |
| `common/` | What every application shares: `config/` (`main.php`: db, cache, mailer, log), `core/` (the generic framework layer; today `helpers/Env`) |
| `console/` | The console application (`./yii`): `config/`, `migrations/` (namespaced, `console\migrations\M<yymmddhhmmss><Name>`) |
| `docker/` | The PHP image (`Dockerfile`, targets `base` and `dev`), PHP and FPM settings, the dev entrypoint, the dev nginx config |

Classes autoload through Composer's PSR-4 map (`api\`, `common\`, `console\`); the `@api`, `@common` and `@console` aliases (`common/config/bootstrap.php`) are for files. `common` never uses anything from `api` or `console`.

## Configuration

Settings come only from environment variables, read with `common\core\helpers\Env` (`string`, `int`, `bool`, `list`). In development `compose.yaml` passes them to the container; a variable without a default is required, and the app refuses to start without it. There are no `*-local.php` files and no `.env` inside `backend/`.

`YII_ENV` (`dev`, `test`, `prod`) and `YII_DEBUG` come from the environment too (`common/config/constants.php`); without them the app runs as production. In `dev`, the debug panel (`/debug`) and Gii (`/gii`) are on.

## Static analysis

PHPStan runs at level 8 (`phpstan.neon`). `Yii::$app` is typed as nullable, so code that needs a component asks for it with its type, `Instance::ensure('db', Connection::class)`, instead of reading `Yii::$app->db`.
