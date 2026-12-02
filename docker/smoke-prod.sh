#!/bin/sh
# Boot the production image on an isolated docker network and check that
# GET /up answers 200.
#
# Why this exists: `docker build --target prod` proves the image compiles, not
# that it runs. Without a boot nothing catches a broken entrypoint, a missing
# extension or a wrong php-fpm socket. This runs in `make ci`, so GitHub and
# Bitbucket get the same check for free.
#
# No host port is published: the request is made from a container on the same
# network. That keeps the check working on a docker-in-docker runner, where
# published ports live in another namespace.
#
# Both "/up" and "/" are checked: a stale nginx upstream (a dead app address,
# which answers 502) shows on both, while a missing asset or a broken view only
# shows on "/".
#
# /up and / only need the application, so MariaDB and Redis are skipped through
# WAIT_FOR_SERVICES=false and RUN_MIGRATIONS=false. "/" also runs the web
# middleware (session, cookies), so the session and cache stores are switched to
# the in-memory ones; with the default database driver "/" is a 500 without a
# database, which is exactly the trap this smoke test is here to catch.

set -eu

IMAGE="${1:-credentia/app:prod}"

NETWORK="credentia-smoke-$$"
APP="credentia-smoke-app-$$"
APP2="credentia-smoke-app2-$$"
WEB="credentia-smoke-web-$$"

# A fixed subnet so the second app container can be given a known address: the
# regression this guards against is nginx holding on to a dead address.
SUBNET="172.31.199.0/24"
APP2_IP="172.31.199.250"

cleanup() {
    docker rm -f "${WEB}" "${APP}" >/dev/null 2>&1 || true
    docker network rm "${NETWORK}" >/dev/null 2>&1 || true
}
trap cleanup EXIT INT TERM

# A throwaway key per run: the smoke test never touches real data and no key is
# written down anywhere.
APP_KEY="base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')"

docker network create --subnet "${SUBNET}" "${NETWORK}" >/dev/null
echo "smoke: booting ${IMAGE}"

docker run -d --name "${APP}" \
    --network "${NETWORK}" \
    --network-alias app \
    -e APP_ENV=production \
    -e APP_DEBUG=false \
    -e APP_KEY="${APP_KEY}" \
    -e WAIT_FOR_SERVICES=false \
    -e RUN_MIGRATIONS=false \
    -e SESSION_DRIVER=array \
    -e CACHE_STORE=array \
    -e QUEUE_CONNECTION=sync \
    -e MAIL_MAILER=log \
    "${IMAGE}" >/dev/null

docker run -d --name "${WEB}" \
    --network "${NETWORK}" \
    --network-alias web \
    -v "$(pwd)/docker/nginx.conf:/etc/nginx/conf.d/default.conf:ro" \
    nginx:alpine >/dev/null

wait_for_nginx() {
    attempt=0
    while [ "${attempt}" -lt 60 ]; do
        attempt=$((attempt + 1))
        if docker run --rm --network "${NETWORK}" alpine sh -c \
            'wget -q -O /dev/null -T 2 http://web/up && wget -q -O /dev/null -T 2 http://web/' >/dev/null 2>&1; then
            return 0
        fi
        sleep 2
    done
    return 1
}

if ! wait_for_nginx; then
    echo "smoke: ${IMAGE} did not answer GET /up and GET / with 200" >&2
    docker logs "${APP}" 2>&1 | tail -20 >&2
    docker exec "${APP}" sh -c 'tail -20 storage/logs/laravel.log 2>/dev/null' >&2 || true
    docker logs "${WEB}" 2>&1 | tail -5 >&2
    exit 1
fi
echo "smoke: ${IMAGE} answered GET /up with 200 and GET / with 200"

# The app now comes back on a different address, the way it does after
# "make up" recreates it because the image changed. nginx must follow the name,
# not stay with the address it resolved at startup.
docker rm -f "${APP}" >/dev/null
docker run -d --name "${APP2}" \
    --network "${NETWORK}" \
    --network-alias app \
    --ip "${APP2_IP}" \
    -e APP_ENV=production \
    -e APP_DEBUG=false \
    -e APP_KEY="${APP_KEY}" \
    -e WAIT_FOR_SERVICES=false \
    -e RUN_MIGRATIONS=false \
    -e SESSION_DRIVER=array \
    -e CACHE_STORE=array \
    -e QUEUE_CONNECTION=sync \
    -e MAIL_MAILER=log \
    "${IMAGE}" >/dev/null
APP="${APP2}"

if ! wait_for_nginx; then
    echo "smoke: nginx did not follow the app to a new address (stale upstream)" >&2
    docker logs "${APP}" 2>&1 | tail -20 >&2
    docker logs "${WEB}" 2>&1 | tail -10 >&2
    exit 1
fi
echo "smoke: nginx followed the app to ${APP2_IP} without a restart"
