#!/usr/bin/env bash
# The database behind `pest --parallel`: one migrated template, one clone per worker.
#
# Why: eight workers cannot share one schema. `RefreshDatabase` wraps a transaction
# around each test, but the suites also write on the context connections, and two
# workers emptying the same table is a failure nobody can read. A clone per worker is
# the cheapest isolation there is, and the template is what keeps the price at one
# migration run instead of eight: `migrate:fresh` once, then a dump-and-restore per
# worker, which is milliseconds for a schema this size.
#
# The cache key is the migrations themselves (path and mtime): a changed migration
# rebuilds the template. The workers are cloned again on every run, because a test can
# leave a row behind (the Functional suite commits, it has no transaction to roll
# back) and a worker that starts a run with yesterday's rows is a test that fails for
# a reason nobody wrote. Cloning eight small schemas is a second or two; a flaky suite
# is an afternoon.
#
# The root login is never typed here: the client inside the mariadb container picks
# the password up from that container's own environment.
#
# Called by `make test-db`; the environment it needs is set there:
#   GATE_PROJECT       the compose project the stack lives in
#   GATE_COMPOSE_FILE  docker/compose.test.yml (or docker/compose.yml for STACK=dev)
#   GATE_OVERRIDE      docker/compose.ci.yml in CI, empty on a laptop
#
# Usage: ./scripts/test-databases.sh <base database> <template database> <workers>
set -euo pipefail

base="${1:?usage: test-databases.sh <base database> <template database> <workers>}"
template="${2:?usage: test-databases.sh <base database> <template database> <workers>}"
workers="${3:?usage: test-databases.sh <base database> <template database> <workers>}"

compose=(docker compose -p "${GATE_PROJECT:?GATE_PROJECT is not set}" -f "${GATE_COMPOSE_FILE:?GATE_COMPOSE_FILE is not set}")
if [ -n "${GATE_OVERRIDE:-}" ]; then
    compose+=(-f "${GATE_OVERRIDE}")
fi

# Root SQL inside the mariadb container. The password comes from that container's
# environment, so it is never written into a command line, a file or this script.
root_sql() {
    "${compose[@]}" exec -T mariadb sh -c \
        'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$@"' -- "$@"
}

# The application, pointed at the template: every context connection goes there too,
# because the suites share one schema across contexts (see tests/TestCase.php).
template_php() {
    "${compose[@]}" exec -T \
        -e DB_DATABASE="${template}" \
        -e SHARED_DB_DATABASE="${template}" \
        -e CATALOG_DB_DATABASE="${template}" \
        -e ENROLLMENT_DB_DATABASE="${template}" \
        -e CERTIFICATION_DB_DATABASE="${template}" \
        -e TRAINEE_DB_DATABASE="${template}" \
        app php "$@"
}

key() {
    find database/migrations -name '*.php' -printf '%T@ %p\n' | sort | sha256sum | cut -c1-32
}

clone_into() {
    local target="$1"

    root_sql -e "DROP DATABASE IF EXISTS \`${target}\`; CREATE DATABASE \`${target}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

    tmp="/tmp/clone-$$-$RANDOM.sql"

    # Two steps, not one pipe: a dump that dies inside a pipe into a restore exits with the
    # restore's status, which is zero, and the worker schema is left empty - a failure that
    # reads like 180 broken tests rather than one broken clone.
    "${compose[@]}" exec -T mariadb sh -c \
        'exec mariadb-dump -uroot -p"$MARIADB_ROOT_PASSWORD" --single-transaction --skip-lock-tables --no-tablespaces "$1" > "$2"' \
        -- "${template}" "$tmp" || { echo "test-db: dumping ${template} for ${target} failed" >&2; exit 1; }

    "${compose[@]}" exec -T mariadb sh -c \
        'exec mariadb -uroot -p"$MARIADB_ROOT_PASSWORD" "$1" < "$2"' \
        -- "${target}" "$tmp" || { echo "test-db: restoring ${target} failed" >&2; exit 1; }

    "${compose[@]}" exec -T mariadb rm -f "$tmp" || true
}

current=$(key)
stored=$("${compose[@]}" exec -T app cat storage/.gate/template.key 2>/dev/null | tr -d '[:space:]' || true)

# The key says the migrations are the ones the template was built from; it does not say the
# template is still there. A volume that survived while the database did not (`make
# nuke-test` drops the volumes it knows about, and a key written into a shared one is a key
# about nothing) leaves a matching key and no schema behind it - and a dump of a missing
# schema piped into a restore exits zero, so the failure surfaces much later as a suite
# that cannot find a table. The template is asked for by name as well as by key.
template_exists() {
    [ "$(root_sql -N -B -e "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '${template}'" | tr -d '[:space:]')" != "0" ]
}

if [ "${stored}" != "${current}" ] || ! template_exists; then
    echo "test-db: migrating the template database ${template} (key ${current})"
    root_sql -e "CREATE DATABASE IF NOT EXISTS \`${template}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    template_php artisan migrate:fresh --force
    "${compose[@]}" exec -T app sh -c 'mkdir -p storage/.gate && printf %s "$1" > storage/.gate/template.key' -- "${current}"
else
    echo "test-db: the template database ${template} matches database/migrations (key ${current})"
fi

cloned=0

# The name is not this script's invention: Laravel's own parallel support switches a
# worker to `<database>_test_<token>` (TestDatabases::testDatabase()), so cloning into
# that name is what makes the framework's switch and this clone the same database
# instead of two.
# All of them at once. Each clone is a dump piped into a restore: one at a time that is
# roughly ten seconds of a gate step that has nothing else to do, and the server has the
# cores. `wait` reports the first failure, so a clone that dies is still a failure.
for index in $(seq 1 "${workers}"); do
    clone_into "${base}_test_${index}"
    cloned=$((cloned + 1))
done

# A clone that produced an empty schema is a failure now, not a suite full of "table does
# not exist" later. One table in the first worker schema is the whole check.
empty=""

if [ "$(root_sql -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${base}_test_1'" | tr -d '[:space:]')" = "0" ]; then
    echo "test-db: the worker databases are empty; the template did not restore" >&2
    exit 1
fi

echo "test-db: ${workers} worker databases (${base}_test_1..${base}_test_${workers}), ${cloned} cloned this run"
