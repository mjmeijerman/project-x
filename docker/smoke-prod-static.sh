#!/bin/sh
# PW-13: the production stack is booted from the *shipped* compose file and asked for the
# panel's static files. They used to be answered 404: deploy/docker-compose.prod.yml gave
# nginx nginx.conf and nothing else, so /var/www/html/public did not exist inside that
# container, every /build/*, /css/filament/* and /js/filament/* request fell through
# try_files to Laravel, and a customer's panel loaded without CSS or JS.
#
# Why this and not a unit test: the defect was in the compose file, and nothing but
# starting that file and making the request can see it. The mount is read from
# deploy/docker-compose.prod.yml (the app and nginx services as declared), and the
# requests are made through deploy/nginx.conf (the config that ships), from a container on
# the stack's own network - no host port, so this still works on a docker-in-docker
# runner.
#
# Point it at a compose file without the mount and it fails:
#   COMPOSE_FILE=/tmp/old-compose.yml docker/smoke-prod-static.sh
#
# Usage: docker/smoke-prod-static.sh [image]     (default vakproef/app:prod)

set -eu

IMAGE="${1:-vakproef/app:prod}"
COMPOSE_FILE="${COMPOSE_FILE:-deploy/docker-compose.prod.yml}"

# The shipped file requires APP_PORT, because a port with a default is how two instances
# ended up on one port. This test publishes no port at all (the override below resets
# it), so a throwaway value is all it needs to satisfy the interpolation.
export APP_PORT="${APP_PORT:-8095}"

if [ ! -f "${COMPOSE_FILE}" ]; then
    echo "static: ${COMPOSE_FILE} does not exist" >&2
    exit 1
fi

PROJECT="vakproef-smoke-static-$$"
WORK="$(mktemp -d)"

cleanup() {
    docker compose -p "${PROJECT}" -f "${COMPOSE_FILE}" -f "${WORK}/override.yml" \
        down --volumes --remove-orphans >/dev/null 2>&1 || true
    rm -rf "${WORK}"
}
trap cleanup EXIT INT TERM

# The shipped file, with only what a smoke test needs to differ: no database or redis to
# wait for (the two pages under test query nothing), in-memory session and cache, and no
# published port - the requests come from a container on the stack's network.
cat >"${WORK}/override.yml" <<YAML
services:
  app:
    image: ${IMAGE}
    environment:
      APP_KEY: "base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
      APP_ENV: production
      APP_DEBUG: "false"
      # The shipped file takes the instance's name from its own environment file, which a
      # smoke test has none of, so it names one here: a deployment without a name stops
      # at boot on purpose (config/instance.php), and the pages below are read, not
      # served, so the name only has to exist.
      TENANT: "vakproef1"
      WAIT_FOR_SERVICES: "false"
      RUN_MIGRATIONS: "false"
      SESSION_DRIVER: array
      CACHE_STORE: array
      QUEUE_CONNECTION: sync
      MAIL_MAILER: log
      REDIS_HOST: ""
    depends_on: !reset {}
  nginx:
    depends_on: !reset {}
    ports: !reset []
YAML

echo "static: booting ${IMAGE} from ${COMPOSE_FILE}"
docker compose -p "${PROJECT}" -f "${COMPOSE_FILE}" -f "${WORK}/override.yml" \
    up -d --no-deps app nginx >"${WORK}/up.log" 2>&1 || {
    echo "static: the stack did not start:" >&2
    tail -20 "${WORK}/up.log" >&2
    exit 1
}

compose() {
    docker compose -p "${PROJECT}" -f "${COMPOSE_FILE}" -f "${WORK}/override.yml" "$@"
}

# nginx starts before php-fpm can answer, and its healthcheck is /up, so this waits for
# the first request that gets a response at all.
attempt=0
while [ "${attempt}" -lt 60 ]; do
    attempt=$((attempt + 1))
    if compose exec -T nginx sh -c \
        'wget -q -O /dev/null -T 2 http://127.0.0.1/up' >/dev/null 2>&1; then
        break
    fi
    sleep 2
done

if [ "${attempt}" -ge 60 ]; then
    echo "static: the stack never answered GET /up" >&2
    compose logs --tail 20 >&2
    exit 1
fi

# The checks run inside nginx, which is where the assets either are or are not: the same
# request path a browser takes, answered by the config that ships.
compose exec -T nginx sh -s <<'CHECK'
set -eu

fail() {
    echo "static: $*" >&2
    exit 1
}

base="http://127.0.0.1"

headers() { wget -S -q -O /dev/null -T 5 "$1" 2>&1 | tr -d '\r'; }
status()  { headers "$1" | awk 'tolower($1) ~ /^http\//{print $2; exit}'; }
ctype()   { headers "$1" | awk 'tolower($1) == "content-type:"{print $2; exit}'; }

# A stylesheet or script is served when the status is 200 *and* the type is the one the
# browser needs: a 200 that carries text/html is Laravel's 404 page and would style
# nothing.
expect() {
    path=$1
    kind=$2
    code=$(status "${base}${path}")
    type=$(ctype "${base}${path}")

    [ -n "${code}" ] || fail "GET ${path} got no response"
    [ "${code}" = "200" ] || fail "GET ${path} answered ${code}, not 200 (content-type: ${type})"

    case "${kind}" in
        css)  printf '%s' "${type}" | grep -q '^text/css' || fail "GET ${path} is ${type}, not text/css" ;;
        js)   printf '%s' "${type}" | grep -q 'javascript' || fail "GET ${path} is ${type}, not a javascript type" ;;
        page) ;;
        *)    fail "unknown expectation ${kind}" ;;
    esac

    echo "static: GET ${path} 200 ${type}"
}

# PW-13, half one: the built assets exist inside nginx at all. A missing directory is
# named as the missing mount it is, not as the 500 the request would otherwise become.
for dir in /var/www/html/public/build /var/www/html/public/css/filament /var/www/html/public/js/filament; do
    [ -d "${dir}" ] || fail "nginx has no ${dir}: public/ is not mounted into it (PW-13)"
done

# The names are whatever the image built - a hashed asset is discovered, never hardcoded.
BUILD_CSS=$(ls /var/www/html/public/build/assets/*.css 2>/dev/null | head -1)
BUILD_JS=$(ls /var/www/html/public/build/assets/*.js 2>/dev/null | head -1)
FILAMENT_CSS=$(ls /var/www/html/public/css/filament/*/*.css 2>/dev/null | head -1)
FILAMENT_JS=$(ls /var/www/html/public/js/filament/*/*.js 2>/dev/null | head -1)

for found in "${BUILD_CSS}" "${BUILD_JS}" "${FILAMENT_CSS}" "${FILAMENT_JS}"; do
    [ -n "${found}" ] || fail "the image built no asset to ask for (found: '${found}')"
done

echo "static: nginx sees $(basename "${BUILD_CSS}"), $(basename "${FILAMENT_CSS}"), $(basename "${FILAMENT_JS}")"

expect "${BUILD_CSS#/var/www/html/public}" css
expect "${BUILD_JS#/var/www/html/public}" js
expect "${FILAMENT_CSS#/var/www/html/public}" css
expect "${FILAMENT_JS#/var/www/html/public}" js

# PW-13, half two: the page a customer actually loads. Its links are absolute (built from
# APP_URL), so the path is stripped and asked for here - which is also the only way a link
# to a host this stack does not answer for can be checked at all.
page=$(wget -q -O - -T 5 "${base}/admin/login") || fail "GET /admin/login failed"
printf '%s' "${page}" | grep -q 'vakproef-panel-tokens' ||
    fail "GET /admin/login is not the panel's login page"

links=$(printf '%s' "${page}" \
    | grep -oE '(href|src)="[^"]+\.(css|js)[^"]*"' \
    | sed -e 's/^[a-z]*="//' -e 's/"$//' -e 's/[?#].*$//' -e 's#^https\?://[^/]*##' \
    | sort -u)

count=$(printf '%s\n' "${links}" | grep -c . || true)
[ "${count}" -ge 5 ] || fail "the panel's login page links ${count} stylesheets and scripts; expected the panel's own"

printf '%s\n' "${links}" | grep -q '^/css/filament/' ||
    fail "the panel's login page carries no /css/filament/ stylesheet: nothing to check"

printf '%s\n' "${links}" | while read -r link; do
    case "${link}" in
        *.css) expect "${link}" css ;;
        *.js)  expect "${link}" js ;;
        *)     expect "${link}" page ;;
    esac
done

echo "static: every stylesheet and script on /admin/login answered 200 with the right type"

# The header this stack exists to get right, read off the responses a browser gets.
#
# A file never reaches PHP, so the edge's map is the only thing that can put a policy on
# it - and the proxy in front adds none any more, so a missing entry here is a file
# response with no policy at all. A page is the other half: the application's policy must
# arrive alone (a browser enforces the intersection of two, and the panel's Alpine
# components need 'unsafe-eval'), which is what the FastCGI location's silence buys.
# tests/Arch/EdgeHeaderConfigTest.php reads this file's config; this reads the wire.
csp()   { headers "${base}$1" | grep -i '^[[:space:]]*content-security-policy:' || true; }
cspno() { headers "${base}$1" | grep -ci '^[[:space:]]*content-security-policy:' || true; }

file_policy() {
    path=$1
    count=$(cspno "${path}")
    header=$(csp "${path}")

    [ "${count}" = "1" ] || fail "GET ${path} carries ${count} Content-Security-Policy headers, not one (${header})"
    printf '%s' "${header}" | grep -q "default-src 'none'" ||
        fail "GET ${path} does not carry the file policy: ${header}"
    printf '%s' "${header}" | grep -q 'sandbox' ||
        fail "GET ${path} carries no sandbox: ${header}"

    echo "static: GET ${path} one CSP, the file policy"
}

page_policy() {
    path=$1
    count=$(cspno "${path}")
    header=$(csp "${path}")

    [ "${count}" = "1" ] || fail "GET ${path} carries ${count} Content-Security-Policy headers, not one (${header})"
    printf '%s' "${header}" | grep -q "script-src [^;]*'unsafe-eval'" ||
        fail "GET ${path} carries no 'unsafe-eval' in script-src: ${header}"

    echo "static: GET ${path} one CSP, the application policy"
}

file_policy /favicon.ico
file_policy /robots.txt
file_policy "${BUILD_CSS#/var/www/html/public}"
file_policy "${FILAMENT_JS#/var/www/html/public}"
page_policy /login
page_policy /admin/login

echo "static: every file response carried one policy and every page carried the application's"
CHECK

echo "static: ${IMAGE} serves the panel's assets from ${COMPOSE_FILE}"
