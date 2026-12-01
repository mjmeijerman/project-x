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
# /up only needs the application, so MariaDB and Redis are skipped through
# WAIT_FOR_SERVICES=false and RUN_MIGRATIONS=false.

set -eu

IMAGE="${1:-credentia/app:prod}"

NETWORK="credentia-smoke-$$"
APP="credentia-smoke-app-$$"
WEB="credentia-smoke-web-$$"

cleanup() {
    docker rm -f "${WEB}" "${APP}" >/dev/null 2>&1 || true
    docker network rm "${NETWORK}" >/dev/null 2>&1 || true
}
trap cleanup EXIT INT TERM

# A throwaway key per run: the smoke test never touches real data and no key is
# written down anywhere.
APP_KEY="base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')"

docker network create "${NETWORK}" >/dev/null
echo "smoke: booting ${IMAGE}"

docker run -d --name "${APP}" \
    --network "${NETWORK}" \
    --network-alias app \
    -e APP_ENV=production \
    -e APP_DEBUG=false \
    -e APP_KEY="${APP_KEY}" \
    -e WAIT_FOR_SERVICES=false \
    -e RUN_MIGRATIONS=false \
    "${IMAGE}" >/dev/null

docker run -d --name "${WEB}" \
    --network "${NETWORK}" \
    --network-alias web \
    -v "$(pwd)/docker/nginx.conf:/etc/nginx/conf.d/default.conf:ro" \
    nginx:alpine >/dev/null

attempt=0
while [ "${attempt}" -lt 60 ]; do
    attempt=$((attempt + 1))
    if docker run --rm --network "${NETWORK}" alpine \
        wget -q -O /dev/null -T 2 http://web/up >/dev/null 2>&1; then
        echo "smoke: ${IMAGE} answered GET /up with 200"
        exit 0
    fi
    sleep 2
done

echo "smoke: ${IMAGE} did not answer GET /up with 200 after $((attempt * 2))s" >&2
docker logs "${APP}" 2>&1 | tail -20 >&2
docker logs "${WEB}" 2>&1 | tail -5 >&2
exit 1
