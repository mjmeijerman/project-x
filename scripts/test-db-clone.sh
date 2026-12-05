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
# test-databases.sh knows the key and the migration order, so ask it - it clones one
# worker schema nobody needs, which is a second.
if ! root_sql -N -e "SELECT 1 FROM information_schema.schemata WHERE schema_name='${template}'" | grep -q 1; then
    ./scripts/test-databases.sh "${target%_*}" "${template}" 1 >/dev/null
fi

root_sql -e "DROP DATABASE IF EXISTS \`${target}\`; CREATE DATABASE \`${target}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
"${compose[@]}" exec -T mariadb sh -c \
    'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --skip-lock-tables --no-tablespaces "$1" | exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$2"' \
    -- "${template}" "${target}"

echo "test-db-clone: ${target} cloned from ${template}"
