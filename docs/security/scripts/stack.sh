#!/usr/bin/env bash
# Bring the production image up for the pentest, and take it down again.
#
#   docs/security/scripts/stack.sh up      build-config, start, wait for /up
#   docs/security/scripts/stack.sh down    stop it and delete its volumes
#   docs/security/scripts/stack.sh seed    the accounts the report's fixtures table names
#   docs/security/scripts/stack.sh exec ...  run a command inside the app container
#
# It refuses to run under the development project name, and it publishes only on
# 127.0.0.1 in the 3420-3429 block: the machine has other stacks, and the gate pins
# 172.31.199.0/24, which this stack never joins.
set -euo pipefail

here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
repo=$(cd "$here/../../.." && pwd)
compose_file="$here/compose.pentest.yml"

export APP_PORT=${APP_PORT:-3420}
export MARIADB_PORT=${MARIADB_PORT:-3421}
export REDIS_PORT=${REDIS_PORT:-3422}
export MAILPIT_PORT=${MAILPIT_PORT:-3424}
export APP_DEBUG=${APP_DEBUG:-false}
# A throwaway key: this stack lives for one report and never ships.
export APP_KEY=${APP_KEY:-base64:$(openssl rand -base64 32)}
export PENTEST_IMAGE=${PENTEST_IMAGE:-vakproef/app:prod}

dc() { docker compose -p vakproef-pentest -f "$compose_file" "$@"; }

case "${1:-}" in
  up)
    dc up -d --wait --wait-timeout 300
    echo "up: http://127.0.0.1:${APP_PORT}  (mail: http://127.0.0.1:${MAILPIT_PORT})"
    ;;
  down)
    dc down -v --remove-orphans
    docker network rm vakproef-pentest >/dev/null 2>&1 || true
    echo "down: containers, volumes and network gone"
    ;;
  seed)
    # The demo admin, the browser-journey fixtures and the demo course. All three
    # refuse outside local/testing in code, and the entrypoint has already run
    # `config:cache` against APP_ENV=production, so passing -e APP_ENV=local alone
    # changes nothing: the cache has to go first, and be put back afterwards. The
    # pages under test still answer in production mode, which is the point.
    dc exec -T app php artisan config:clear --no-interaction >/dev/null
    dc exec -T app php artisan migrate --force --no-interaction
    dc exec -T -e APP_ENV=local app php artisan vakproef:dev-admin --no-interaction
    dc exec -T -e APP_ENV=local app php artisan db:seed --class=E2eSeeder --force --no-interaction
    for relay in catalog:outbox:relay trainee:outbox:relay certification:outbox:relay vakproef:outbox:relay; do
      dc exec -T app php artisan "$relay" --limit=1000 >/dev/null 2>&1 || true
    done
    dc exec -T app php artisan config:cache --no-interaction >/dev/null
    echo "seed: admin, anna/bram/carlijn/daan, demo course"
    ;;
  exec)
    shift
    dc exec -T app "$@"
    ;;
  logs)
    dc logs --tail=100 "${@:2}"
    ;;
  *)
    echo "usage: $0 up|down|seed|exec|logs" >&2
    exit 2
    ;;
esac
