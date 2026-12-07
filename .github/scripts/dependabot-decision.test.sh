#!/usr/bin/env bash
# The decision script, held to the six answers that matter - without GitHub, without a
# token, without a runner. Run it anywhere bash is: `bash .github/scripts/dependabot-decision.test.sh`.
#
# It is a test of a gate, so the cases are the ones that would let a bad merge through:
# a non-Dependabot pull request, a major bump, a check that is still running, and a check
# that failed. The two allowed cases are the ones the owner asked for: patch and minor.
#
# tests/Arch/DependencyAutomationRulesTest.php runs this file, so `make ci` runs it too.
set -uo pipefail

script="$(dirname "$0")/dependabot-decision.sh"
failures=0
cases=0

# The gate CI actually runs on a pull request: ci.yml's four jobs.
required='image quality tests browser'

# all_checks <state-of-every-check> - the four required checks, all in that bucket.
all_checks() {
    printf '%s\n' "image:$1" "quality:$1" "tests:$1" "browser:$1"
}

# expect <label> <allow|wait|refuse> <expected-exit> <variables...> -- <AUTHOR=... etc>
expect() {
    local label=$1 want=$2 want_status=$3
    shift 3

    local output status first
    output=$(env "$@" bash "$script" 2>&1)
    status=$?
    first=$(printf '%s\n' "$output" | head -1)
    cases=$((cases + 1))

    if [ "$first" = "$want" ] && [ "$status" = "$want_status" ]; then
        printf '  ok   %-42s %s (%s): %s\n' "$label" "$want" "$status" "$(printf '%s\n' "$output" | sed -n 2p)"
        return 0
    fi

    failures=$((failures + 1))
    printf '  FAIL %-42s wanted %s/%s, got %s/%s: %s\n' "$label" "$want" "$want_status" "$first" "$status" "$output"
}

patch_type='version-update:semver-patch'
minor_type='version-update:semver-minor'
major_type='version-update:semver-major'

printf 'dependabot-decision: %s\n' "$script"

# -- what the owner asked for ------------------------------------------------
expect 'patch update, gate green' allow 0 \
    "AUTHOR=dependabot[bot]" "UPDATE_TYPE=$patch_type" "REQUIRED_CHECKS=$required" \
    "CHECKS=$(all_checks pass)" 'GATE_SHA=abc1234' 'HEAD_SHA=abc1234'

expect 'minor update, gate green' allow 0 \
    "AUTHOR=dependabot[bot]" "UPDATE_TYPE=$minor_type" "REQUIRED_CHECKS=$required" \
    "CHECKS=$(all_checks pass)" 'GATE_SHA=abc1234' 'HEAD_SHA=abc1234'

# -- what must never happen --------------------------------------------------
expect 'major update, gate green' refuse 20 \
    "AUTHOR=dependabot[bot]" "UPDATE_TYPE=$major_type" "REQUIRED_CHECKS=$required" \
    "CHECKS=$(all_checks pass)"

expect 'not dependabot, gate green' refuse 20 \
    'AUTHOR=mjmeijerman' "UPDATE_TYPE=$patch_type" "REQUIRED_CHECKS=$required" \
    "CHECKS=$(all_checks pass)"

expect 'no author at all' refuse 20 \
    "UPDATE_TYPE=$patch_type" "REQUIRED_CHECKS=$required" "CHECKS=$(all_checks pass)"

expect 'unclassifiable update type' refuse 20 \
    "AUTHOR=dependabot[bot]" "UPDATE_TYPE=version-update:unknown" "REQUIRED_CHECKS=$required" \
    "CHECKS=$(all_checks pass)"

# -- the gate is not a promise: pending waits, red refuses -------------------
expect 'browser still running' wait 10 \
    "AUTHOR=dependabot[bot]" "UPDATE_TYPE=$patch_type" "REQUIRED_CHECKS=$required" \
    "CHECKS=$(all_checks pass | grep -v '^browser:' ; echo browser:pending)"

expect 'no checks reported at all' wait 10 \
    "AUTHOR=dependabot[bot]" "UPDATE_TYPE=$patch_type" "REQUIRED_CHECKS=$required" 'CHECKS='

expect 'one check failed, three green' refuse 20 \
    "AUTHOR=dependabot[bot]" "UPDATE_TYPE=$patch_type" "REQUIRED_CHECKS=$required" \
    "CHECKS=$(all_checks pass | grep -v '^tests:' ; echo tests:fail)"

expect 'a check was skipped' refuse 20 \
    "AUTHOR=dependabot[bot]" "UPDATE_TYPE=$patch_type" "REQUIRED_CHECKS=$required" \
    "CHECKS=$(all_checks pass | grep -v '^browser:' ; echo browser:skipping)"

expect 'a check was cancelled' refuse 20 \
    "AUTHOR=dependabot[bot]" "UPDATE_TYPE=$patch_type" "REQUIRED_CHECKS=$required" \
    "CHECKS=$(all_checks pass | grep -v '^image:' ; echo image:cancel)"

# A push during the wait moves the head; the verdict then belongs to another commit.
expect 'head moved under the verdict' refuse 20 \
    "AUTHOR=dependabot[bot]" "UPDATE_TYPE=$patch_type" "REQUIRED_CHECKS=$required" \
    "CHECKS=$(all_checks pass)" 'GATE_SHA=abc1234' 'HEAD_SHA=def5678'

# A check that never appears is not a pass either: while the gate has not started, the
# pull request has three green checks and no image check, and that is a wait.
expect 'a required check has not started' wait 10 \
    "AUTHOR=dependabot[bot]" "UPDATE_TYPE=$patch_type" "REQUIRED_CHECKS=$required" \
    "CHECKS=$(all_checks pass | grep -v '^image:')"

printf 'dependabot-decision: %d of %d cases passed\n' "$((cases - failures))" "$cases"

[ "$failures" -eq 0 ]
