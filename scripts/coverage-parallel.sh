#!/usr/bin/env bash
# The measured coverage pass, four chunks at once instead of one after another.
#
# Why: pcov cannot be told to write one report from several processes, and paratest
# refuses coverage outright, so `make coverage` ran the whole suite serially - sixty-five
# seconds of a gate whose other steps are ten. But the split that matters is not the test
# order, it is who needs a database: the chunks are the four suites, each with a schema
# cloned from the same template `make test-db` builds, each writing its own Clover file.
# The gate then reads all four and counts a line as covered when any chunk covered it -
# exactly the number one serial run produced, in a fraction of the wall clock.
#
# Usage: ./scripts/coverage-parallel.sh
#   GATE_PROJECT, GATE_COMPOSE_FILE, GATE_OVERRIDE - the same three `make test-db` passes.
#   TEST_DATABASE, TEST_TEMPLATE_DATABASE - where the clone source lives and what it is called.
set -uo pipefail

compose=(docker compose -p "${GATE_PROJECT:?GATE_PROJECT is not set}" -f "${GATE_COMPOSE_FILE:?GATE_COMPOSE_FILE is not set}")
if [ -n "${GATE_OVERRIDE:-}" ]; then
    compose+=(-f "${GATE_OVERRIDE}")
fi

base="${TEST_DATABASE:?TEST_DATABASE is not set}"
template="${TEST_TEMPLATE_DATABASE:-${base}_template}"
logdir="${CI_LOG_DIR:-/tmp/vakproef-gate}"
mkdir -p "${logdir}"

chunks=(Unit Integration Functional Arch)
declare -a pids=()

for chunk in "${chunks[@]}"; do
    database="${base}_cov_$(echo "${chunk}" | tr '[:upper:]' '[:lower:]')"

    GATE_PROJECT="${GATE_PROJECT}" GATE_COMPOSE_FILE="${GATE_COMPOSE_FILE}" GATE_OVERRIDE="${GATE_OVERRIDE:-}" \
        ./scripts/test-db-clone.sh "${template}" "${database}" >"${logdir}/coverage-${chunk}-clone.log" 2>&1 || {
            cat "${logdir}/coverage-${chunk}-clone.log"
            exit 1
        }

    (
        # A token is what gives a faked disk a root of its own, and the Integration chunk
        # is the only one that fakes one: `Storage::fake('public')` in
        # BrandUploadPipelineTest writes a file and reads it back, and chunks sharing a
        # root lose it to whichever chunk emptied the directory in between - seen as
        # `getimagesize(...): Failed to open stream: No such file or directory`.
        #
        # The other chunks keep the environment they had, on purpose: the Functional chunk
        # is where the two-process race tests live, and a token there is a changed cache
        # prefix and a changed storage root - a changed race window, for no benefit.
        token=()
        if [ "${chunk}" = Integration ]; then
            token=(-e TEST_TOKEN=Integration)
        fi

        "${compose[@]}" exec -T "${token[@]}" \
            -e DB_DATABASE="${database}" \
            -e SHARED_DB_DATABASE="${database}" \
            -e CATALOG_DB_DATABASE="${database}" \
            -e ENROLLMENT_DB_DATABASE="${database}" \
            -e CERTIFICATION_DB_DATABASE="${database}" \
            -e TRAINEE_DB_DATABASE="${database}" \
            app php -d memory_limit=1G -d pcov.enabled=1 -d xdebug.mode=off \
            ./vendor/bin/pest "tests/${chunk}" --coverage --coverage-clover="/tmp/clover-${chunk}.xml"
    ) >"${logdir}/coverage-${chunk}.log" 2>&1 &
    pids+=("$!")
done

status=0

for i in "${!chunks[@]}"; do
    if ! wait "${pids[$i]}"; then
        echo "coverage: the ${chunks[$i]} run failed; its log follows" >&2
        cat "${logdir}/coverage-${chunks[$i]}.log" >&2
        status=1
    fi
done

if [ "${status}" -ne 0 ]; then
    exit "${status}"
fi

"${compose[@]}" exec -T app php -d pcov.enabled=0 scripts/coverage-gate.php \
    /tmp/clover-Unit.xml /tmp/clover-Integration.xml /tmp/clover-Functional.xml /tmp/clover-Arch.xml
