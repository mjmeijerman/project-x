#!/usr/bin/env bash
# Proves what a developer is promised after "down -v && make up": the panel answers,
# its stylesheet loads, the demo admin exists and nothing is left to migrate.
#
# Called by "make from-scratch", and usable on its own against a stack that is up:
#   ./docker/dev-loop-check.sh http://localhost:8080
set -euo pipefail

BASE_URL="${1:?usage: dev-loop-check.sh <base-url, e.g. http://localhost:8080>}"

compose() {
    docker compose -f docker/compose.yml ${COMPOSE_OVERRIDE:+-f "${COMPOSE_OVERRIDE}"} "$@"
}

fetch() {
    curl -sS -o /tmp/dev-loop-body -w '%{http_code}' "$1"
}

check_http() {
    local url="$1" expected="${2:-200}" code
    code="$(fetch "${url}")"

    if [ "${code}" != "${expected}" ]; then
        echo "dev-loop-check: ${url} answered ${code}, expected ${expected}" >&2
        exit 1
    fi

    echo "  [ok] GET ${url} -> ${code}"
}

check_http "${BASE_URL}/up"

# The login page is what tells styled from unstyled: without Filament's published
# assets it is still a 200, and a wall of black text on white.
check_http "${BASE_URL}/admin/login"

mapfile -t stylesheets < <(grep -o 'href="[^"]*filament[^"]*\.css[^"]*"' /tmp/dev-loop-body | sed -e 's/^href="//' -e 's/"$//' | sort -u)

if [ "${#stylesheets[@]}" -eq 0 ]; then
    echo "dev-loop-check: the login page links no Filament stylesheet, so the panel is unstyled" >&2
    exit 1
fi

for stylesheet in "${stylesheets[@]}"; do
    case "${stylesheet}" in
        http*) check_http "${stylesheet}" ;;
        *) check_http "${BASE_URL}${stylesheet}" ;;
    esac
done

if compose exec -T app php artisan vakproef:dev-admin --check; then
    echo "  [ok] the demo admin exists"
else
    echo "dev-loop-check: the demo admin is missing" >&2
    exit 1
fi

pending="$(compose exec -T app php artisan migrate:status | grep -c 'Pending' || true)"

if [ "${pending}" != "0" ]; then
    # `make up` runs `make migrate` itself, so a pending migration here means the
    # step was skipped (an app container that was not recreated) - name the fix.
    echo "dev-loop-check: ${pending} migration(s) still pending; run 'make migrate'" >&2
    exit 1
fi

echo "  [ok] no migration is pending"
echo "dev-loop-check: the loop works from empty"
