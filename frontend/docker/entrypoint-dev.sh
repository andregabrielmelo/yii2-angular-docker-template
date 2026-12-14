#!/bin/sh
# Development entrypoint. Starting the dev server (the default command) first runs `npm ci` when
# node_modules (a volume) was installed from another package-lock.json, or never, so
# `docker compose up` works on a fresh clone and after a dependency change. Any other command
# (npm test, npm run lint...) runs as given.
set -eu

if [ "${1:-}" = "npx" ] && [ "${2:-}" = "ng" ] && [ "${3:-}" = "serve" ]; then
    stamp=node_modules/.package-lock.sha256
    wanted=$(sha256sum package-lock.json | cut -d' ' -f1)
    if [ ! -f "$stamp" ] || [ "$(cat "$stamp")" != "$wanted" ]; then
        npm ci --no-audit --no-fund
        echo "$wanted" > "$stamp"
    fi
fi

exec "$@"
