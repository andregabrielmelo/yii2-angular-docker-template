#!/usr/bin/env bash
# Deploys the app on the server: pulls the images .env names (the latest tag, which CI moves on
# every release) and starts them with Docker Compose, which runs the migrations (the one-shot
# `migrate` service) before the API. The Deploy job in images.yml runs it over SSH as the forced
# command of its own key, so that key can run nothing else (deploy/README.md, Automatic deploys).
#
# On the server, in its folder (/srv/app, or APP_DEPLOYMENT) next to compose.prod.yaml and .env:
#   ./deploy.sh          # pull and start latest
#   ./deploy.sh <sha>    # roll back (or forward) to one published commit
#
# A commit given here lasts until the next deploy: .env keeps naming latest. Over SSH the argument
# is the command the client asked for (SSH_ORIGINAL_COMMAND); CI asks for none.
#
# When the release's Compose file arrives on standard input, as CI sends it, the script refuses a
# release whose file differs from the server's compose.prod.yaml: a topology change needs the new file,
# and any new .env variable, put in place by hand first.
#
# If pulling or starting the release fails, the script starts the images that were running before
# again (by digest, since latest has moved), and exits non-zero.
set -euo pipefail

deployment="${APP_DEPLOYMENT:-/srv/app}"
compose_file=compose.prod.yaml
images=(API_IMAGE WEB_IMAGE)
declare -A services=([API_IMAGE]=api [WEB_IMAGE]=web)

fail() {
    echo "error: $*" >&2
    exit 1
}

tag="${1:-${SSH_ORIGINAL_COMMAND:-}}"
[[ -z $tag || $tag =~ ^[0-9a-f]{40}$ ]] || fail "expected nothing (latest) or a full commit SHA (40 lowercase hex digits), got '$tag'"

cd "$deployment"

exec 9> .deploy.lock
flock -n 9 || fail "another deploy is running"

if [[ ! -t 0 ]]; then
    incoming="$(mktemp)"
    trap 'rm -f "$incoming"' EXIT
    cat > "$incoming"
    if [[ -s $incoming ]] && ! cmp -s "$incoming" "$compose_file"; then
        diff -u "$compose_file" "$incoming" >&2 || true
        fail "this release's deploy/compose.prod.yaml differs from the server's $compose_file (diff above). Copy it here, add any new variable from its env.template to .env, then run: $deployment/deploy.sh"
    fi
fi

compose() {
    docker compose -f "$compose_file" --env-file .env "$@"
}

# The digest of the image a service's container runs now, if it was pulled from a registry.
running_image() {
    local container
    container="$(compose ps -q "$1" 2>/dev/null || true)"
    [[ -n $container ]] || return 0
    docker image inspect -f '{{if .RepoDigests}}{{index .RepoDigests 0}}{{end}}' \
        "$(docker inspect -f '{{.Image}}' "$container")" 2>/dev/null || true
}

declare -A previous=()
for name in "${images[@]}"; do
    previous[$name]="$(running_image "${services[$name]}")"
    if [[ -n $tag ]]; then
        # Exported: Compose prefers the shell's variables to .env's.
        current="$(grep -E "^$name=" .env | tail -n 1 | cut -d= -f2- || true)"
        [[ ${current##*/} == *:* ]] || fail "$name in .env should look like registry/repository/name:tag, got '$current'"
        export "$name=${current%:*}:$tag"
    fi
done

echo "Deploying ${tag:-latest}"
if ! compose pull --quiet || ! compose up -d --wait; then
    echo "Deploying ${tag:-latest} failed" >&2
    if [[ -n ${previous[API_IMAGE]} && -n ${previous[WEB_IMAGE]} ]]; then
        echo "Starting the images that were running before: ${previous[API_IMAGE]}, ${previous[WEB_IMAGE]}" >&2
        API_IMAGE="${previous[API_IMAGE]}" WEB_IMAGE="${previous[WEB_IMAGE]}" compose up -d || true
    fi
    exit 1
fi

compose ps
echo "Deployed ${tag:-latest}"
