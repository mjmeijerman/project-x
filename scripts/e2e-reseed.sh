#!/usr/bin/env bash
# The instance each browser spec starts from: one seeded template, one restore per spec.
#
# `make e2e` runs one spec file per invocation, and every one of them needs the same
# starting point - a fresh schema, the demo admin, the seeded catalog and its
# invitations, and the outbox relays that put those invitations in the mailbox. That used
# to be a `migrate:fresh` plus a seed plus five relays before every spec: about three
# seconds each, which is thirty seconds of the run spent rebuilding a state that never
# changed. The template is built once (and rebuilt when a migration or a seeder changes),
# and each spec restores it: a dump and a restore of a schema this size, in well under a
# second.
#
# What is restored is *identical* every time: that is the property the specs rely on, and
# it is why this is a restore and not a truncate-and-reseed - a spec that leaves a row
# behind cannot leak it into the next one.
#
# The key is the migrations and the seeders (path and mtime): a changed migration or a
# changed seeder rebuilds the template. Relaying happens inside the template, so the
# invitation mails are sent once per template and the link in them keeps resolving, because
# the token lives in the restored rows.
#
# Usage: ./scripts/e2e-reseed.sh <database>
#   GATE_PROJECT, GATE_COMPOSE_FILE, GATE_OVERRIDE - the same three `make test-db` passes.
set -euo pipefail

database="${1:?usage: e2e-reseed.sh <database>}"

compose=(docker compose -p "${GATE_PROJECT:?GATE_PROJECT is not set}" -f "${GATE_COMPOSE_FILE:?GATE_COMPOSE_FILE is not set}")
if [ -n "${GATE_OVERRIDE:-}" ]; then
    compose+=(-f "${GATE_OVERRIDE}")
fi

template='vakproef_e2e_template'
keyfile='storage/.gate/e2e.key'

# Root SQL inside the mariadb container: the client reads the password from that
# container's own environment, so it never appears in a command line or a file.
root_sql() {
    "${compose[@]}" exec -T mariadb sh -c \
        'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$@"' -- "$@"
}

# The application pointed at one schema: every context connection follows, because the
# six names are the same database in this stack (see docker/compose.test.yml).
php_on() {
    local db="$1"
    shift

    "${compose[@]}" exec -T \
        -e DB_DATABASE="${db}" \
        -e SHARED_DB_DATABASE="${db}" \
        -e CATALOG_DB_DATABASE="${db}" \
        -e ENROLLMENT_DB_DATABASE="${db}" \
        -e CERTIFICATION_DB_DATABASE="${db}" \
        -e TRAINEE_DB_DATABASE="${db}" \
        app php "$@"
}

key() {
    find database/migrations database/seeders -name '*.php' -printf '%T@ %p\n' | sort | sha256sum | cut -c1-32
}

restore() {
    local target="$1"

    root_sql -e "DROP DATABASE IF EXISTS \`${target}\`; CREATE DATABASE \`${target}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    "${compose[@]}" exec -T mariadb sh -c \
        'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --skip-lock-tables --no-tablespaces "$1" | exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$2"' \
        -- "${template}" "${target}"
}

current=$(key)
stored=$("${compose[@]}" exec -T app cat "${keyfile}" 2>/dev/null | tr -d '[:space:]' || true)

if [ "${stored}" != "${current}" ]; then
    echo "e2e-db: building the seeded template ${template} (key ${current})"
    root_sql -e "DROP DATABASE IF EXISTS \`${template}\`; CREATE DATABASE \`${template}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

    php_on "${template}" artisan migrate:fresh --force >/dev/null
    php_on "${template}" artisan vakproef:dev-admin >/dev/null
    php_on "${template}" artisan db:seed --class=E2eSeeder --force >/dev/null

    for command in catalog:outbox:relay trainee:outbox:relay outbox:relay certification:outbox:relay vakproef:outbox:relay; do
        php_on "${template}" artisan "${command}" --limit=1000 >/dev/null
    done

    "${compose[@]}" exec -T app sh -c 'mkdir -p storage/.gate && printf %s "$1" > "$2"' -- "${current}" "${keyfile}"
fi

# A restore drops the database, and the scheduler is relaying out of it a second or two
# ahead of this: a relay whose connection dies while it holds an outbox row leaves that
# row claimed, and the mail it was carrying then does not arrive until the claim expires -
# which is longer than a spec's sixty-second deadline. Pausing the scheduler for the
# restore (a pause, not a restart: same process, same loop) is what makes the restore
# invisible to whatever it was doing.
running=$("${compose[@]}" ps --status running --quiet scheduler 2>/dev/null || true)

if [ -n "${running}" ]; then
    "${compose[@]}" pause scheduler >/dev/null 2>&1 || true
    trap '"${compose[@]}" unpause scheduler >/dev/null 2>&1 || true' EXIT
fi

restore "${database}"

if [ -n "${running}" ]; then
    "${compose[@]}" unpause scheduler >/dev/null 2>&1 || true
    trap - EXIT
fi

echo "e2e-db: ${database} restored from ${template} (key ${current})"
