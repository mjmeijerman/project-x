#!/usr/bin/env bash
# The browser journey: one seeded instance, one spec file at a time.
#
# Why one at a time: a spec file starts from a freshly seeded database, and a second one
# running beside it reseeds what the first one's browser is reading - the invitation tokens
# a spec signs in with are rows in that database. So the loop is serial and each spec gets
# its own restore from the seeded template.
#
# What this file replaces is the copy of that loop that lived in the Makefile: a `compose
# run --rm` per spec (a container created and destroyed ten times), and a reseed spelled out
# in shell. Here the browser container is started once and reused with `docker exec`, and
# the reseed is scripts/e2e-reseed.sh.
#
# Usage: ./scripts/e2e-run.sh
#   E2E_SPECS  the spec files, in order (space separated). Empty runs the whole folder.
set -uo pipefail

specs="${E2E_SPECS:-}"

project="${TEST_PROJECT:?TEST_PROJECT is not set}"
compose_file="${GATE_COMPOSE_FILE:-docker/compose.test.yml}"
override="${GATE_OVERRIDE:-}"
base="${TEST_DATABASE:-vakproef_testing}"
cli=/opt/e2e/node_modules/@playwright/test/cli.js

compose=(docker compose -p "${project}" -f "${compose_file}")
if [ -n "${override}" ]; then
    compose+=(-f "${override}")
fi

reseed() {
    GATE_PROJECT="${project}" GATE_COMPOSE_FILE="${compose_file}" GATE_OVERRIDE="${override}" \
        ./scripts/e2e-reseed.sh "${base}"
}

# A killed run can leave the scheduler paused: the reseed pauses it around a restore and a
# SIGKILL does not run the trap that unpauses it. Unpausing first is idempotent, and it
# saves the next run from a stack whose outbox never drains.
"${compose[@]}" unpause scheduler >/dev/null 2>&1 || true

# The journey's own services. Idempotent: `make ci-full` has them up already, and a bare
# `make e2e` starts them here.
"${compose[@]}" --profile e2e --profile scheduler up -d --no-build --wait --wait-timeout 180 \
    nginx mailpit scheduler >/dev/null || exit 1

container="${project}-e2e-run"

docker rm -f "${container}" >/dev/null 2>&1 || true
"${compose[@]}" --profile e2e run -d --name "${container}" --entrypoint sh e2e -c 'sleep 86400' >/dev/null || exit 1

# A failed run keeps its container: the trace of a failure is the one artefact a person
# wants afterwards, and it now lives outside the checkout (see playwright.config.ts).
keep=0
trap 'if [ "${keep}" -eq 0 ]; then docker rm -f "${container}" >/dev/null 2>&1 || true; else
    echo "e2e: the browser container is kept - make e2e-traces copies its traces to /tmp/e2e-traces"; fi' EXIT

status=0
for spec in ${specs}; do
    echo "e2e: ${spec}"
    { reseed && docker exec -e E2E_SPEC="${spec}" "${container}" node "${cli}" test "${spec}"; } || { status=$?; keep=1; break; }
done

exit "${status}"
