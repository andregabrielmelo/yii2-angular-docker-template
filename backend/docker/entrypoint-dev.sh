#!/bin/sh
# Development entrypoint. Starting the API (the default `php-fpm` command) first installs the
# dependencies when vendor/ is missing and applies pending migrations, so `docker compose up`
# works on a fresh clone. Any other command (composer, ./yii, codecept) runs as given.
set -eu

if [ "${1:-}" = "php-fpm" ]; then
    if [ ! -f vendor/autoload.php ]; then
        composer install --no-interaction --no-progress
    fi
    ./yii migrate --interactive=0
fi

exec docker-php-entrypoint "$@"
