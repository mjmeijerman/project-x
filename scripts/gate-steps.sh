#!/usr/bin/env bash
# The steps of the gate that do not depend on each other, at the same time.
#
# Why a script and not `make -j4`: with -j the four steps share one output stream, so
# a failure is a needle in a haystack and the answer to "how long did static analysis
# take" is gone. Each step here writes its own log and its own duration, the step's
# exit code is the result, every failing log is reprinted at the end in full, and the
# exit is non-zero when any of them failed.
#
# Nothing is skipped and nothing is reordered: the same targets `make ci` runs one
# after the other, with the same STACK, started together.
#
# Usage: ./scripts/gate-steps.sh lint stan assets test
set -uo pipefail

logdir="${CI_LOG_DIR:-/tmp/vakproef-gate}"
make="${MAKE:-make}"

if [ "$#" -eq 0 ]; then
    echo "gate-steps: name at least one make target" >&2
    exit 2
fi

mkdir -p "${logdir}"

steps=("$@")
declare -a pids=()

for step in "${steps[@]}"; do
    rm -f "${logdir}/${step}.log" "${logdir}/${step}.seconds"
    (
        started=$(date +%s)
        "${make}" --no-print-directory "${step}" >"${logdir}/${step}.log" 2>&1
        status=$?
        echo "$(( $(date +%s) - started ))" >"${logdir}/${step}.seconds"
        exit "${status}"
    ) &
    pids+=("$!")
done

declare -a failed=()

for i in "${!steps[@]}"; do
    if ! wait "${pids[$i]}"; then
        failed+=("${steps[$i]}")
    fi
done

echo
for step in "${steps[@]}"; do
    printf 'gate: %-8s %5ss  %s\n' \
        "${step}" \
        "$(cat "${logdir}/${step}.seconds" 2>/dev/null || echo '?')" \
        "${logdir}/${step}.log"
done

if [ "${#failed[@]}" -eq 0 ]; then
    echo "gate: ${#steps[@]} steps in parallel, every one passed"
    exit 0
fi

for step in "${failed[@]}"; do
    echo
    echo "===== ${step} failed: ${logdir}/${step}.log ====="
    cat "${logdir}/${step}.log"
done

echo
echo "gate: ${#failed[@]} of ${#steps[@]} steps failed: ${failed[*]}"
exit 1
