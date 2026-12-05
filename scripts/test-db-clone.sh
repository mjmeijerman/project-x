#!/usr/bin/env bash
# One more schema from the template `make test-db` already builds.
#
# Why: `make coverage` used to run its measured pass against `vakproef_testing` - the same
# schema `make e2e` restores before every spec file, and the same one an ad-hoc `pest` run
# uses. That is fine while the steps are one after the other; it is wrong the moment the
# gate runs them together, because two processes then own one database and the failure is
# a lock, not a line. The clone costs a dump and a restore (well under a second), so each
# concurrent step gets a schema of its own instead of a rule about who waits for whom.
#
# The template is built by `scripts/test-databases.sh` (migrations, and the key that
# decides when it is rebuilt). This script never invents a second template: it clones.
#
# Usage: ./scripts/test-db-clone.sh <template database> <target database>
#   GATE_PROJECT, GATE_COMPOSE_FILE, GATE_OVERRIDE - the same three `make test-db` passes.
set -euo pipefail

template="${1:?usage: test-db-clone.sh <template database> <target database>}"
target="${2:?usage: test-db-clone.sh <template database> <target database>}"

compose=(docker compose -p "${GATE_PROJECT:?GATE_PROJECT is not set}" -f "${GATE_COMPOSE_FILE:?GATE_COMPOSE_FILE is not set}")
if [ -n "${GATE_OVERRIDE:-}" ]; then
    compose+=(-f "${GATE_OVERRIDE}")
fi

root_sql() {
    "${compose[@]}" exec -T mariadb sh -c \
        'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$@"' -- "$@"
}

# No template yet (a cold machine, or a changed migration): the builder in
# test-databases.sh knows the key and the migration order, so ask it - it clones one worker
# schema nobody needs, which is a second. Four coverage chunks ask at the same time on a
# cold machine, so the build is behind a lock: without it they drop and recreate the same
# template under each other and every dump fails with "unknown database".
template_exists() {
    [ "$(root_sql -N -B -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '${template}'" | tr -d '[:space:]')" != "0" ]
}

if ! template_exists; then
    exec 9>/tmp/vakproef-template-build.lock
    flock 9

    if ! template_exists; then
        ./scripts/test-databases.sh "${TEST_DATABASE:-vakproef_testing}" "${template}" 1 >/dev/null
    fi

    flock -u 9
fi

root_sql -e "DROP DATABASE IF EXISTS \`${target}\`; CREATE DATABASE \`${target}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# One temp file per process: the four coverage chunks clone at the same time, and a shared
# path means one chunk loads another chunk's dump.
tmp="/tmp/clone-$$.sql"

# Dump and load as two steps rather than one pipe: a dump that fails half way through a pipe
# into a restore exits with the restore's status, which is zero, and the target is left
# empty - a failure that shows up minutes later as "table doesn't exist" in a suite.
"${compose[@]}" exec -T mariadb sh -c \
    'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --skip-lock-tables --no-tablespaces "$1" > "$2"' \
    -- "${template}" "$tmp" || { echo "test-db-clone: dumping ${template} failed" >&2; exit 1; }

"${compose[@]}" exec -T mariadb sh -c \
    'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$1" < "$2"' \
    -- "${target}" "$tmp" || { echo "test-db-clone: restoring ${target} failed" >&2; exit 1; }

root_sql -e "SELECT 1" >/dev/null 2>&1 || true
"${compose[@]}" exec -T mariadb rm -f "$tmp" || true

tables=$(root_sql -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${target}'" | tr -d '[:space:]')

if [ "${tables}" = "0" ]; then
    echo "test-db-clone: ${target} restored empty from ${template}" >&2
    exit 1
fi

echo "test-db-clone: ${target} cloned from ${template}"
