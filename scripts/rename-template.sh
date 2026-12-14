#!/usr/bin/env bash
# Turns the template into your project: its display name and a slug made from it go everywhere
# the template's own names are (the Compose project, the image names, the app's title, the
# browser storage and lock keys, the Composer and npm package names), then this script deletes
# itself. Run it once, on a fresh copy, from anywhere in the repository:
#
#   scripts/rename-template.sh "Acme Tasks"              # slug acme-tasks
#   scripts/rename-template.sh "Acme Tasks" acme         # choose the slug
#
# Review the result with `git diff`, then commit it. With Docker running, it also refreshes
# backend/composer.lock's hash (in the api container); otherwise it prints the command for later. The Compose project name changes, so the
# development stack starts with new, empty volumes (docker compose down --volumes the old one).
set -euo pipefail

cd "$(dirname "$0")/.."

usage() {
    echo "Usage: scripts/rename-template.sh \"Display Name\" [slug]" >&2
    exit 2
}

[ $# -ge 1 ] && [ $# -le 2 ] || usage
name=$1
slug=${2:-$(printf '%s' "$name" | tr '[:upper:]' '[:lower:]' | sed -E 's/[^a-z0-9]+/-/g; s/^-+//; s/-+$//')}

if [ -z "$name" ] || printf '%s' "$name" | grep -q "[\"'\\\\\`\$<>]"; then
    echo "The display name can't be empty or contain quotes, backslashes, \$, < or >." >&2
    exit 2
fi
if ! printf '%s' "$slug" | grep -Eq '^[a-z][a-z0-9-]{0,38}[a-z0-9]$'; then
    echo "The slug \"$slug\" must be 2 to 40 lowercase letters, digits and dashes, starting with a letter." >&2
    exit 2
fi
if ! grep -q '^COMPOSE_PROJECT_NAME=yii2-angular-docker-template$' .env.example; then
    echo "This copy has already been renamed." >&2
    exit 1
fi
command -v perl >/dev/null || { echo "perl is required." >&2; exit 1; }

# replace FILE FROM TO: every occurrence of FROM, taken literally, becomes TO.
replace() {
    local file=$1
    [ -f "$file" ] || { echo "Missing $file: has the template changed?" >&2; exit 1; }
    if ! FROM=$2 grep -qF -- "$2" "$file"; then
        echo "\"$2\" not found in $file: has the template changed?" >&2
        exit 1
    fi
    FROM=$2 TO=$3 perl -pi -e 's/\Q$ENV{FROM}\E/$ENV{TO}/g' "$file"
}

# The Compose project (containers, networks, volumes) and the production images.
replace .env.example 'COMPOSE_PROJECT_NAME=yii2-angular-docker-template' "COMPOSE_PROJECT_NAME=$slug"
replace compose.yaml '${COMPOSE_PROJECT_NAME:-yii2-angular-docker-template}' "\${COMPOSE_PROJECT_NAME:-$slug}"
replace deploy/compose.prod.yaml '${COMPOSE_PROJECT_NAME:-app}' "\${COMPOSE_PROJECT_NAME:-$slug}"
replace deploy/compose.prod.yaml 'app-api:latest' "$slug-api:latest"
replace deploy/compose.prod.yaml 'app-web:latest' "$slug-web:latest"
replace deploy/env.template 'COMPOSE_PROJECT_NAME=app' "COMPOSE_PROJECT_NAME=$slug"
replace deploy/env.template 'app-api:latest' "$slug-api:latest"
replace deploy/env.template 'app-web:latest' "$slug-web:latest"
replace scripts/smoke-test.sh 'app-api:smoke' "$slug-api:smoke"
replace scripts/smoke-test.sh 'app-web:smoke' "$slug-web:smoke"
replace scripts/smoke-test.sh 'app-smoke' "$slug-smoke"
replace .github/workflows/images.yml '"app-$image:smoke"' "\"$slug-\$image:smoke\""
replace .github/workflows/images.yml 'app-api:smoke and app-web:smoke' "$slug-api:smoke and $slug-web:smoke"
replace deploy/README.md '`app-smoke`' "\`$slug-smoke\`"
replace CLAUDE.md 'as app-smoke' "as $slug-smoke"

# The name people see: emails, the page title, the top bar.
replace .env.example 'APP_NAME=App' "APP_NAME=$name"
replace compose.yaml '${APP_NAME:-App}' "\${APP_NAME:-$name}"
replace deploy/compose.prod.yaml '${APP_NAME:-App}' "\${APP_NAME:-$name}"
replace deploy/env.template 'APP_NAME=App' "APP_NAME=$name"
replace backend/common/config/main.php "Env::string('APP_NAME', 'App')" "Env::string('APP_NAME', '$name')"
replace backend/common/config/params.php "Env::string('APP_NAME', 'App')" "Env::string('APP_NAME', '$name')"
replace frontend/src/app/core/constants/app-name.ts "APP_NAME = 'App'" "APP_NAME = '$name'"
replace frontend/src/index.html '<title>App</title>' "<title>$name</title>"
replace README.md '# Yii2 + Angular Docker template' "# $name"

# Keys in the browser's storage, its locks and channels: two apps on one origin don't share them.
replace frontend/src/app/core/services/theme-service.ts "'app.theme'" "'$slug.theme'"
replace frontend/public/theme-init.js "'app.theme'" "'$slug.theme'"
replace frontend/src/app/core/enums/theme.ts "localStorage['app.theme']" "localStorage['$slug.theme']"
replace frontend/src/app/core/services/auth-service.ts "'app.auth.refresh'" "'$slug.auth.refresh'"
replace frontend/src/app/core/services/auth-service.ts "'app.auth.session'" "'$slug.auth.session'"

# Package names.
replace backend/composer.json '"name": "yii2-angular-docker-template/backend"' "\"name\": \"$slug/backend\""
replace frontend/package.json '"name": "frontend"' "\"name\": \"$slug-frontend\""
replace frontend/package-lock.json '"name": "frontend"' "\"name\": \"$slug-frontend\""

# composer.lock's content hash covers the package name: refresh it (no package changes).
lock_command='docker compose run --rm --no-deps api composer update --lock --no-install --no-scripts --no-plugins'
if command -v docker >/dev/null && docker info >/dev/null 2>&1; then
    echo "Refreshing backend/composer.lock's hash in the api container (builds its image the first time)..."
    $lock_command
else
    echo "Docker isn't running: refresh backend/composer.lock's hash later with" >&2
    echo "  $lock_command" >&2
fi

rm -- "$0"

cat <<DONE
Renamed to "$name" ($slug). Next:
  git diff                        # review it
  docker compose down --volumes   # if the template's stack was running: its volumes keep the old name
  docker compose up -d
DONE
