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
suffix=''
scheduler='scheduler'
app_service='app'
catcher='mailpit'

compose=(docker compose -p "${GATE_PROJECT:?GATE_PROJECT is not set}" -f "${GATE_COMPOSE_FILE:?GATE_COMPOSE_FILE is not set}")
if [ -n "${GATE_OVERRIDE:-}" ]; then
    compose+=(-f "${GATE_OVERRIDE}")
fi

template="vakproef_e2e_template${suffix}"
keyfile="storage/.gate/e2e${suffix}.key"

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
        "${app_service}" php "$@"
}

# The key covers three things, and the third is the one that looks odd until it bites:
# the migrations and the seeders decide the schema and the rows, and the mail catcher's
# container decides whether the invitations the template relays still exist anywhere. A
# template whose invitation mails were delivered to a catcher that has since been removed
# restores rows that say "sent" with nothing in the mailbox - a spec then waits sixty
# seconds for a mail nobody will send. A new catcher is a new template, and the template
# build is what re-sends them.
key() {
    {
        find database/migrations database/seeders -name '*.php' -printf '%T@ %p\n' | sort
        "${compose[@]}" ps --all --quiet "${catcher}" 2>/dev/null || echo 'no-catcher'
    } | sha256sum | cut -c1-32
}

# Mailpit keeps its messages in memory: a catcher that was stopped and started again has
# the same container id and an empty mailbox, so the key above still matches what it did
# when the template was built while the invitations the template relayed are gone. Asking
# the catcher is the only honest answer to "is this template's mail still there".
mailbox_has_seed() {
    "${compose[@]}" exec -T "${app_service}" php -r '
        $host = getenv("MAIL_HOST") ?: "mailpit";
        $url = "http://".$host.":8025/api/v1/search?query=".rawurlencode("to:anna@example.com");
        $context = stream_context_create(["http" => ["timeout" => 5, "ignore_errors" => true]]);
        $body = @file_get_contents($url, false, $context);

        exit(is_string($body) && (json_decode($body, true)["total"] ?? 0) > 0 ? 0 : 1);
    ' >/dev/null 2>&1
}

restore() {
    local target="$1"

    # Nothing legitimate is connected to a schema between two specs, and a request the last
    # spec left in flight holds a metadata lock that makes DROP DATABASE wait forever -
    # behind a paused scheduler, this script waiting on itself. Connections to this schema
    # are closed first; no spec is running, so there is nothing to interrupt.
    root_sql -e "SELECT CONCAT('KILL ', id, ';') FROM information_schema.processlist WHERE db = '${target}' AND id <> CONNECTION_ID();" \
        | root_sql >/dev/null 2>&1 || true
    root_sql -e "DROP DATABASE IF EXISTS \`${target}\`; CREATE DATABASE \`${target}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

    tmp="/tmp/e2e-$$.sql"

    # Two steps, not one pipe: a dump that dies inside a pipe into a restore exits with the
    # restore's status, which is zero, and the spec then starts against an empty schema - a
    # failure that reads like an application bug twenty seconds later.
    "${compose[@]}" exec -T mariadb sh -c \
        'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --skip-lock-tables --no-tablespaces "$1" > "$2"' \
        -- "${template}" "$tmp" || { echo "e2e-db: dumping ${template} failed" >&2; exit 1; }

    "${compose[@]}" exec -T mariadb sh -c \
        'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$1" < "$2"' \
        -- "${target}" "$tmp" || { echo "e2e-db: restoring ${target} failed" >&2; exit 1; }

    "${compose[@]}" exec -T mariadb rm -f "$tmp" || true

    tables=$(root_sql -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${target}'" | tr -d '[:space:]')

    if [ "${tables}" = "0" ]; then
        echo "e2e-db: ${target} restored empty from ${template}" >&2
        exit 1
    fi
}

current=$(key)
stored=$("${compose[@]}" exec -T app cat "${keyfile}" 2>/dev/null | tr -d '[:space:]' || true)

# The key says the template was built from these migrations and seeders; it does not say the
# template is still there, nor that the catcher still holds the mail its build relayed.
template_exists() {
    [ "$(root_sql -N -B -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '${template}'" | tr -d '[:space:]')" != "0" ]
}

if [ "${stored}" = "${current}" ] && { ! template_exists || ! mailbox_has_seed; }; then
    echo "e2e-db: ${template} is missing or the catcher has forgotten the seeded mail, rebuilding"
    stored=''
fi

if [ "${stored}" != "${current}" ]; then
    echo "e2e-db: building the seeded template ${template} (key ${current})"
    root_sql -e "DROP DATABASE IF EXISTS \`${template}\`; CREATE DATABASE \`${template}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

    php_on "${template}" artisan migrate:fresh --force >/dev/null
    php_on "${template}" artisan vakproef:dev-admin >/dev/null
    php_on "${template}" artisan db:seed --class=E2eSeeder --force >/dev/null

    for command in catalog:outbox:relay trainee:outbox:relay outbox:relay certification:outbox:relay vakproef:outbox:relay; do
        php_on "${template}" artisan "${command}" --limit=1000 >/dev/null
    done

    "${compose[@]}" exec -T "${app_service}" sh -c 'mkdir -p storage/.gate && printf %s "$1" > "$2"' -- "${current}" "${keyfile}"
fi

# A restore drops the database, and the scheduler is relaying out of it a second or two
# ahead of this: a relay whose connection dies while it holds an outbox row leaves that
# row claimed, and the mail it was carrying then does not arrive until the claim expires -
# which is longer than a spec's sixty-second deadline. Pausing the scheduler for the
# restore (a pause, not a restart: same process, same loop) is what makes the restore
# invisible to whatever it was doing.
running=$("${compose[@]}" ps --status running --quiet "${scheduler}" 2>/dev/null || true)

if [ -n "${running}" ]; then
    "${compose[@]}" pause "${scheduler}" >/dev/null 2>&1 || true
    trap '"${compose[@]}" unpause "${scheduler}" >/dev/null 2>&1 || true' EXIT
fi

restore "${database}"

if [ -n "${running}" ]; then
    "${compose[@]}" unpause "${scheduler}" >/dev/null 2>&1 || true
    trap - EXIT
fi

echo "e2e-db: ${database} restored from ${template} (key ${current})"
