#!/usr/bin/env bash
# Builds the production images, starts deploy/compose.prod.yaml under a project of its own with
# throwaway secrets, and checks what a user would hit: the app, a deep link, the API's health,
# the security headers, the API reference and its description, signing in (with the refresh
# cookie's attributes) and an authenticated request. Then removes the stack and its volume. CI runs it; so can you:
#   scripts/smoke-test.sh            # SMOKE_PORT=18090 by default
#   scripts/smoke-test.sh --keep     # leave the stack running to look around
set -euo pipefail

cd "$(dirname "$0")/.."

port=${SMOKE_PORT:-18090}
project=${SMOKE_PROJECT:-app-smoke}
keep=false
[ "${1:-}" = "--keep" ] && keep=true

env_file=$(mktemp)
admin_email=smoke-admin@example.com
admin_password=$(openssl rand -hex 12)
cat > "$env_file" <<ENV
API_IMAGE=app-api:smoke
WEB_IMAGE=app-web:smoke
APP_URL=http://localhost:$port
WEB_PORT=$port
DB_PASSWORD=$(openssl rand -hex 16)
JWT_SECRET=$(openssl rand -base64 48)
MAILER_DSN=null://null
MAILER_FROM=no-reply@example.com
ENV

compose() {
    docker compose -f deploy/compose.prod.yaml --env-file "$env_file" -p "$project" "$@"
}

cleanup() {
    status=$?
    if [ "$status" -ne 0 ]; then
        echo "--- logs ---"
        compose logs --no-color --tail 50 || true
    fi
    if [ "$keep" = false ]; then
        compose down --volumes --remove-orphans >/dev/null 2>&1 || true
    else
        echo "Left running at http://localhost:$port (admin: $admin_email, env: $env_file)."
        echo "Stop it with: docker compose -f deploy/compose.prod.yaml --env-file $env_file -p $project down --volumes"
    fi
    [ "$keep" = true ] || rm -f "$env_file"
    exit "$status"
}
trap cleanup EXIT

fail() { echo "FAIL: $*" >&2; exit 1; }
pass() { echo "ok: $*"; }

echo "Building and starting the production stack ($project, port $port)..."
compose up -d --build --quiet-pull
base=http://127.0.0.1:$port

for _ in $(seq 1 60); do
    curl -sf -o /dev/null "$base/api/health-check" && break
    sleep 2
done

body=$(curl -sf "$base/api/health-check") || fail "health check"
[ "$body" = '{"status":"ok","checks":{"db":"ok"}}' ] || fail "health check said $body"
pass "GET /api/health-check: $body"

# Nothing creates users on start, so add an active admin straight to the database: the hash
# comes from the api image's PHP, in the format Yii's validatePassword() accepts.
hash=$(compose exec -T api php -r 'echo password_hash($argv[1], PASSWORD_BCRYPT, ["cost" => 13]);' "$admin_password")
compose exec -T db psql -q -U app -d app -v ON_ERROR_STOP=1 \
    -v email="$admin_email" -v hash="$hash" >/dev/null <<'SQL' || fail "creating the admin"
WITH admin AS (
    INSERT INTO "user" (email, name, password_hash, status)
    VALUES (:'email', 'Admin', :'hash', 'active')
    RETURNING id
)
INSERT INTO auth_assignment (item_name, user_id, created_at)
SELECT 'admin', id::text, extract(epoch FROM now())::int FROM admin;
SQL
pass "admin $admin_email added"

curl -sf "$base/" | grep -q '<app-root>' || fail "the app's index.html"
pass "GET / serves the app"

curl -sf "$base/users?page=2" | grep -q '<app-root>' || fail "deep link fallback"
pass "GET /users?page=2 falls back to index.html"

status=$(curl -s -o /dev/null -w '%{http_code}' "$base/missing.js")
[ "$status" = 404 ] || fail "a missing file answered $status, not 404"
pass "GET /missing.js is a 404"

headers=$(curl -sfI "$base/")
for header in content-security-policy x-content-type-options x-frame-options referrer-policy; do
    echo "$headers" | grep -qi "^$header:" || fail "no $header header"
done
pass "security headers present"

asset=$(curl -sf "$base/" | grep -oE 'main-[A-Za-z0-9]+\.js' | head -1)
curl -sfI "$base/$asset" | grep -qi '^cache-control: public, max-age=31536000, immutable' \
    || fail "$asset is not cached as immutable"
pass "hashed assets are cached for a year"

echo "$headers" | grep -i '^content-security-policy:' | grep -q 'cdn.jsdelivr.net' \
    && fail "the app's CSP allows jsDelivr: only /api/docs may"
docs_headers=$(curl -sfI "$base/api/docs") || fail "the API reference"
echo "$docs_headers" | grep -i '^content-security-policy:' | grep -q "script-src 'self' https://cdn.jsdelivr.net" \
    || fail "the API reference's CSP doesn't allow Scalar"
pass "GET /api/docs, with the CSP that allows Scalar"

# The description the image built (backend/docker/Dockerfile, stage openapi).
curl -sfI "$base/api/docs/openapi.json" | grep -qi '^content-type: application/json' \
    || fail "the API description isn't JSON"
spec=$(curl -sf "$base/api/docs/openapi.json") || fail "the API description"
[[ "$spec" == *'"openapi": "3.1'* ]] || fail "the API description isn't OpenAPI 3.1"
pass "GET /api/docs/openapi.json"

login=$(curl -s -D - -H 'Content-Type: application/json' \
    -d "{\"email\":\"$admin_email\",\"password\":\"$admin_password\"}" "$base/api/auth/login")
echo "$login" | grep -q '^HTTP/[0-9.]* 200' || fail "login: $(echo "$login" | head -1)"
cookie=$(echo "$login" | grep -i '^set-cookie: refresh_token=' || true)
for attribute in 'HttpOnly' 'Secure' 'SameSite=Strict' 'path=/api/auth'; do
    echo "$cookie" | grep -qi "$attribute" || fail "the refresh cookie has no $attribute: $cookie"
done
token=$(echo "$login" | tail -1 | sed -E 's/.*"access_token":"([^"]+)".*/\1/')
pass "POST /api/auth/login, refresh cookie HttpOnly, Secure, SameSite=Strict, path /api/auth"

me=$(curl -sf -H "Authorization: Bearer $token" "$base/api/users/me") || fail "GET /api/users/me"
echo "$me" | grep -q "\"email\":\"$admin_email\"" || fail "users/me: $me"
echo "$me" | grep -q '"role":"admin"' || fail "the admin isn't an admin: $me"
pass "GET /api/users/me as the admin"

echo "Smoke test passed."
