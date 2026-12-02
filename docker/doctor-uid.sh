#!/bin/sh
# Runs the gate's container steps against a checkout owned by a uid that is not the
# container's: a GitHub runner checks out as 1001, the image runs as 1000.
#
# `make ci` calls this before it installs dependencies, so a change that needs to
# write the sources fails here instead of on the runner (PR #1, PR #5).
#
# What it proves, in order:
#   1. `composer install` succeeds even though the checkout is foreign-owned. This is
#      the exact step that failed on run 46896349983, where a post-autoload script
#      published Filament assets into public/.
#   2. The application boots (`artisan about`) without writing the sources.
#   3. The checkout really is foreign-owned: a probe write must be refused, so the
#      check cannot pass by accident on a world-writable directory.
#
# The named volumes (vendor, storage, bootstrap/cache, public/build) stay the real
# ones of a doctor project: Docker seeds them from the image, owned by the image
# user, which is how the development stack gets writable paths at all.
set -eu

IMAGE=${1:-credentia/app:dev}
PROJECT=credentia-doctor-$$
SOURCE=$(mktemp -d "${TMPDIR:-/tmp}/credentia-doctor.XXXXXX")
# CI adds docker/compose.ci.yml through COMPOSE_OVERRIDE (the Composer and npm
# download caches); honouring it keeps the doctor's install warm on a runner.
FILES="-f docker/compose.yml -f docker/compose.doctor.yml"
[ -n "${COMPOSE_OVERRIDE:-}" ] && FILES="${FILES} -f ${COMPOSE_OVERRIDE}"
COMPOSE="docker compose -p ${PROJECT} ${FILES}"

cleanup() {
    # DOCTOR_SOURCE has to be set for the overlay to load, or `down` refuses and the
    # project, its network and its seven volumes stay behind.
    DOCTOR_SOURCE="${SOURCE}" ${COMPOSE} down -v --remove-orphans >/dev/null 2>&1 || true
    # The copy belongs to uid 1001, so removing it needs a container as well.
    docker run --rm -v "${SOURCE}":/w alpine:3 sh -c 'rm -rf /w/* /w/.[!.]*' >/dev/null 2>&1 || true
    rmdir "${SOURCE}" 2>/dev/null || true
}
trap cleanup EXIT INT TERM

docker image inspect "${IMAGE}" >/dev/null 2>&1 || {
    echo "doctor-uid: ${IMAGE} is missing; run 'make dev-image' first" >&2
    exit 1
}

# A copy of the checkout without what the container owns itself (the named volumes)
# and without .git, which no gate step reads.
tar -C . \
    --exclude=./.git \
    --exclude=./vendor \
    --exclude=./node_modules \
    --exclude=./storage \
    --exclude=./bootstrap/cache \
    --exclude=./public/build \
    --exclude=./.env \
    -cf - . | tar -C "${SOURCE}" -xf -

# Hand it to a uid that is not the image's, like a runner checkout.
docker run --rm -v "${SOURCE}":/w alpine:3 chown -R 1001:1001 /w

echo "doctor-uid: running the gate's install and boot against a checkout owned by 1001:1001"

DOCTOR_SOURCE="${SOURCE}" ${COMPOSE} run --rm --no-deps --entrypoint sh app -lc '
    set -eu
    echo "doctor-uid: container runs as $(id -u):$(id -g), sources are $(stat -c %u:%g /var/www/html)"

    if touch /var/www/html/public/.doctor-probe 2>/dev/null; then
        rm -f /var/www/html/public/.doctor-probe
        echo "doctor-uid: FAIL the checkout is writable by the container, so this check proves nothing" >&2
        exit 1
    fi
    echo "doctor-uid: the checkout is read-only for the container, as on a runner"

    composer install --no-interaction --prefer-dist --no-progress >/dev/null
    echo "doctor-uid: composer install finished without writing the sources"

    php artisan about --only=environment >/dev/null
    echo "doctor-uid: the application boots"

    if find /var/www/html/public -maxdepth 1 -name ".doctor-probe" | grep -q .; then
        echo "doctor-uid: FAIL a probe file survived in the checkout" >&2
        exit 1
    fi
'

echo "doctor-uid: OK a checkout the container does not own survives the gate"
