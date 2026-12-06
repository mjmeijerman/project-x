#!/usr/bin/env bash
# Bring the pentest's stacks up, and take them down again.
#
#   stack.sh up             instance A + instance B + the TLS proxy + the clock twin
#   stack.sh down           stop everything and delete its volumes
#   stack.sh seed           the accounts the report's fixtures table names (A and B)
#   stack.sh certs          regenerate the self-signed certificate the proxy uses
#   stack.sh clock <offset> move the clock twin's clock, e.g. `+91d` or `-30s`
#   stack.sh secure on|off  flip SESSION_SECURE_COOKIE on instance A and restart it
#   stack.sh debug on|off   flip APP_DEBUG on instance A and restart it
#   stack.sh exec ...       run a command inside instance A's app container
#   stack.sh logs [svc]     the last 100 lines of one service
#
# It refuses to run under the development project name, and it publishes only on
# 127.0.0.1 in the 3420-3429 block: the machine has other stacks, and the gate pins
# 172.31.199.0/24, which these stacks never join.
set -euo pipefail

here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
compose_a="$here/compose.pentest.yml"
compose_b="$here/compose.pentest-b.yml"
compose_clock="$here/compose.pentest-clock.yml"

# One file, so a restart does not silently invalidate every session and token the
# previous run minted. Git-ignored: these keys are throwaway and belong to no one.
state="$here/.stack.env"
if [ -f "$state" ]; then
    # shellcheck disable=SC1090
    . "$state"
else
    umask 077
    {
        echo "APP_KEY=base64:$(openssl rand -base64 32)"
        echo "APP_KEY_B=base64:$(openssl rand -base64 32)"
    } > "$state"
    # shellcheck disable=SC1090
    . "$state"
fi
export APP_KEY APP_KEY_B

export APP_PORT=${APP_PORT:-3420}
export MARIADB_PORT=${MARIADB_PORT:-3421}
export REDIS_PORT=${REDIS_PORT:-3422}
export VITE_PORT=${VITE_PORT:-3423}
export MAILPIT_PORT=${MAILPIT_PORT:-3424}
export MAILPIT_TEST_PORT=${MAILPIT_TEST_PORT:-3425}
# Two more inside the same block, for the additions this pass needed: instance B's
# front door and the TLS proxy. Both are documented in the report.
export APP_PORT_B=${APP_PORT_B:-3426}
export TLS_PORT=${TLS_PORT:-3428}
export CLOCK_PORT=${CLOCK_PORT:-3429}
export DEBUG_PORT=${DEBUG_PORT:-3427}
# The subnets are defaults like the ports are: another stack on this machine can already
# route 172.29.0.0/16, and docker refuses an overlapping pool. This run used
# 172.31.240.0/24, .241.0/24 and .242.0/24 - never 172.31.199.0/24.
export PENTEST_SUBNET_A=${PENTEST_SUBNET_A:-172.29.77.0/24}
export PENTEST_SUBNET_B=${PENTEST_SUBNET_B:-172.29.78.0/24}
export PENTEST_SUBNET_CLOCK=${PENTEST_SUBNET_CLOCK:-172.29.79.0/24}

export APP_DEBUG=${APP_DEBUG:-false}
export SESSION_SECURE_COOKIE=${SESSION_SECURE_COOKIE:-false}
# Empty is the harness default; deploy/docker-compose.prod.yml ships `*`, and the PW-03
# measurement runs with that value so it measures the deployment and not a stricter stack.
export TRUSTED_PROXIES=${TRUSTED_PROXIES:-}
export PENTEST_IMAGE=${PENTEST_IMAGE:-vakproef/app:prod}
export PENTEST_CLOCK_IMAGE=${PENTEST_CLOCK_IMAGE:-vakproef/app:prod-clock}
export APP_URL=${APP_URL:-http://127.0.0.1:${APP_PORT}}
export APP_URL_B=${APP_URL_B:-http://127.0.0.1:${APP_PORT_B}}

dc_a() { docker compose -p vakproef-pentest -f "$compose_a" "$@"; }
dc_b() { docker compose -p vakproef-pentest-b -f "$compose_b" "$@"; }
dc_c() { docker compose -p vakproef-pentest-clock -f "$compose_clock" "$@"; }

certs() {
    mkdir -p "$here/tls/certs"
    if [ ! -f "$here/tls/certs/pentest.crt" ]; then
        openssl req -x509 -newkey rsa:2048 -nodes -days 7 \
            -keyout "$here/tls/certs/pentest.key" -out "$here/tls/certs/pentest.crt" \
            -subj "/CN=vakproef-pentest.local" \
            -addext "subjectAltName=DNS:vakproef-pentest.local,DNS:localhost,IP:127.0.0.1" >/dev/null 2>&1
        chmod 644 "$here/tls/certs/pentest.key"
        echo "certs: self-signed for vakproef-pentest.local (7 days, throwaway)"
    fi
}

seed_one() {
    local dc=$1
    # The demo admin and the browser-journey fixtures. Both refuse outside local and
    # testing in code, and the entrypoint has already run `config:cache` against
    # APP_ENV=production, so passing -e APP_ENV=local alone changes nothing: the cache
    # has to go first, and be put back afterwards. The pages under test still answer in
    # production mode, which is the point.
    $dc exec -T app php artisan config:clear --no-interaction >/dev/null
    $dc exec -T app php artisan migrate --force --no-interaction
    $dc exec -T -e APP_ENV=local app php artisan vakproef:dev-admin --no-interaction
    $dc exec -T -e APP_ENV=local app php artisan db:seed --class=E2eSeeder --force --no-interaction
    for relay in outbox:relay catalog:outbox:relay trainee:outbox:relay certification:outbox:relay vakproef:outbox:relay; do
        $dc exec -T app php artisan "$relay" --limit=1000 >/dev/null 2>&1 || true
    done
    $dc exec -T app php artisan config:cache --no-interaction >/dev/null
}

clock_network() {
    # The clock twin's own network (PENTEST_SUBNET_CLOCK, default 172.29.79.0/24), and
    # A's data services on it. The
    # names matter: deploy/nginx.conf is used unchanged, and it says `app:9000`.
    docker network create --subnet "$PENTEST_SUBNET_CLOCK" vakproef-pentest-clock >/dev/null 2>&1 || true
    for service in mariadb redis mailpit; do
        container=$(dc_a ps -q "$service" 2>/dev/null || true)
        [ -n "$container" ] || continue
        docker network connect --alias "$service" vakproef-pentest-clock "$container" >/dev/null 2>&1 || true
    done
}

wait_up() {
    local url=$1 tries=60
    for _ in $(seq "$tries"); do
        if curl -fsS -o /dev/null "$url/up" 2>/dev/null; then
            return 0
        fi
        sleep 2
    done
    echo "not up: $url/up" >&2
    return 1
}

case "${1:-}" in
  up)
    certs
    dc_a up -d --wait --wait-timeout 300
    clock_network
    docker build -q --build-arg BASE="$PENTEST_IMAGE" -f "$here/Dockerfile.clock" -t "$PENTEST_CLOCK_IMAGE" "$here" >/dev/null
    dc_c up -d --wait --wait-timeout 300
    dc_b up -d --wait --wait-timeout 300
    wait_up "http://127.0.0.1:${APP_PORT}"
    wait_up "http://127.0.0.1:${APP_PORT_B}"
    echo "up: A http://127.0.0.1:${APP_PORT}  (tls :${TLS_PORT}, clock :${CLOCK_PORT}, mail :${MAILPIT_PORT})"
    echo "    B http://127.0.0.1:${APP_PORT_B}  (mail :${MAILPIT_TEST_PORT})"
    ;;
  down)
    dc_c down -v --remove-orphans || true
    dc_b down -v --remove-orphans || true
    dc_a down -v --remove-orphans || true
    docker network rm vakproef-pentest vakproef-pentest-b vakproef-pentest-clock >/dev/null 2>&1 || true
    echo "down: containers, volumes and networks gone"
    ;;
  seed)
    seed_one dc_a
    seed_one dc_b
    # The seeders invite; a password only exists once the link has been clicked. Doing it
    # here keeps every other script free of "has anna been activated yet".
    PENTEST_A="http://127.0.0.1:${APP_PORT}" python3 "$here/accounts.py"
    echo "seed: A and B - admin, anna (activated), bram/carlijn/daan invited, demo course"
    ;;
  certs)
    certs
    ;;
  clock)
    export FAKETIME=${2:?usage: stack.sh clock '+91d' | '-30s'}
    dc_c up -d --force-recreate --wait --wait-timeout 120 app
    sleep 2
    echo "clock: $(dc_c exec -T app php -r 'echo (new DateTimeImmutable)->format(DATE_ATOM);')"
    ;;
  secure)
    # on/off are for a person; what reaches the container must be the strings Laravel's
    # env() reads as booleans. `off` is not one of them, so it used to arrive as the
    # truthy string "off" and the cookie came out Secure with the flag nominally off.
    case "${2:-}" in
      on|true) export SESSION_SECURE_COOKIE=true ;;
      off|false) export SESSION_SECURE_COOKIE=false ;;
      *) echo "usage: stack.sh secure on|off" >&2; exit 2 ;;
    esac
    dc_a up -d --force-recreate --wait --wait-timeout 180 app
    echo "SESSION_SECURE_COOKIE=${SESSION_SECURE_COOKIE}"
    ;;
  debug)
    export APP_DEBUG=${2:?usage: stack.sh debug on|off}
    dc_a up -d --force-recreate --wait --wait-timeout 180 app
    echo "APP_DEBUG=${APP_DEBUG}"
    ;;
  exec)
    shift
    dc_a exec -T app "$@"
    ;;
  logs)
    dc_a logs --tail=100 "${@:2}"
    ;;
  *)
    echo "usage: $0 up|down|seed|certs|clock <offset>|secure on|off|debug on|off|exec|logs" >&2
    exit 2
    ;;
esac
