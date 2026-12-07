#!/usr/bin/env bash
# The workflow's own step bodies, run without GitHub - and under `bash -e`, the shell
# GitHub actually uses for `run:`, because that is where the bug lived.
#
# The bug: dependabot-decision.sh answers 0 allow, 10 wait, 20 refuse. The step read it as
#
#   output=$(... bash .github/scripts/dependabot-decision.sh)
#   status=$?
#
# Under `-e` the assignment dies on the non-zero substitution, `status=$?` is never
# reached, and a declined major ends the run with "Process completed with exit code 20" -
# ten Dependabot pull requests, every one of them red, nothing auto-merged.
#
# So this test does not read the YAML and trust it. It pulls the `run:` body of "Wait for
# the gate, then decide" and of "Merge" out of the workflow, stubs `gh` and `sleep` on
# PATH and the decision script on disk, and runs the real text with `bash -e`:
#
#  - 10 then 20: the loop sleeps once, then writes the summary and exits 0 (a refusal is
#    a decision, not a failure, and the reason is in the summary);
#  - 0: straight to allow, no sleep;
#  - 2: a crash is not a verdict and the step still fails;
#  - the merge step is reached only when the gate output says allow - and the `if:` that
#    gates it is read from the workflow, not restated here.
#
# tests/Arch/DependencyAutomationRulesTest.php runs this file, so `make ci` runs it too.
set -uo pipefail

here="$(cd "$(dirname "$0")" && pwd)"
workflow="$here/../workflows/dependabot-automerge.yml"

failures=0
cases=0

ok() {
    cases=$((cases + 1))
    printf '  ok   %-52s %s\n' "$1" "$2"
}

bad() {
    cases=$((cases + 1))
    failures=$((failures + 1))
    printf '  FAIL %-52s %s\n' "$1" "$2"
}

# step_run <step name> - the `run: |` body of a step, indentation removed, comments kept.
step_run() {
    awk -v want="$1" '
        !found { if ($0 == "      - name: " want) { found = 1 } next }
        !body  { if ($0 ~ /^        run: \|$/) { body = 1 } next }
        body {
            if ($0 ~ /^          /) { sub(/^          /, ""); print; next }
            if ($0 ~ /^[ \t]*$/) { print ""; next }
            exit
        }
    ' "$workflow"
}

# step_if <step name> - the step's `if:` condition, as written in the workflow.
step_if() {
    awk -v want="$1" '
        !found { if ($0 == "      - name: " want) { found = 1 } next }
        found && /^        if: / { sub(/^        if: /, ""); print; exit }
    ' "$workflow"
}

gate_body=$(step_run 'Wait for the gate, then decide')
merge_body=$(step_run 'Merge')
merge_if=$(step_if 'Merge')

if [ -z "$gate_body" ]; then
    printf '  FAIL %-52s the step "Wait for the gate, then decide" has no run body\n' 'workflow parses'
    exit 1
fi

if [ -z "$merge_body" ]; then
    printf '  FAIL %-52s the step "Merge" has no run body\n' 'workflow parses'
    exit 1
fi

# The line the bug was on: a bare `status=$?` after an assignment that is allowed to fail.
if printf '%s\n' "$gate_body" | grep -qE '^[[:space:]]*status=\$\?[[:space:]]*$'; then
    bad 'the gate captures a non-zero exit' 'a bare `status=$?` is back: `-e` ends the step on it'
else
    ok 'the gate captures a non-zero exit' 'no bare `status=$?`'
fi

# -- the harness -------------------------------------------------------------

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
mkdir -p "$tmp/bin" "$tmp/.github/scripts"

# gh: prints the checks and the head it is told, and records every call.
cat > "$tmp/bin/gh" <<'STUB'
#!/usr/bin/env bash
printf 'gh %s\n' "$*" >> "$GH_CALLS"
case "$1 $2" in
    'pr checks') cat "$GH_CHECKS" ;;
    'pr view')
        case "$*" in
            *headRefOid*) cat "$GH_HEAD" ;;
            *mergeCommit*) echo deadbeefcafe1234 ;;
            *) : ;;
        esac
        ;;
    'pr merge') : ;;
    *) exit 1 ;;
esac
exit 0
STUB

# sleep: a wait is what this test is about, not a wait of 30 s.
cat > "$tmp/bin/sleep" <<'STUB'
#!/usr/bin/env bash
printf 'sleep %s\n' "$*" >> "$SLEEP_CALLS"
STUB
chmod +x "$tmp/bin/gh" "$tmp/bin/sleep"

# The decision script, replaced by a plan: one `code|decision|reason` line per call.
cat > "$tmp/.github/scripts/dependabot-decision.sh" <<'STUB'
#!/usr/bin/env bash
IFS='|' read -r code decision reason < "$STUB_PLAN"
tail -n +2 "$STUB_PLAN" > "$STUB_PLAN.next"
mv "$STUB_PLAN.next" "$STUB_PLAN"
printf '%s\n%s\n' "$decision" "$reason"
exit "$code"
STUB

# run_gate <plan lines> <checks lines> - the real step body, `bash -e`, in $tmp.
run_gate() {
    printf '%s\n' "$1" > "$tmp/plan"
    printf '%s\n' "$2" > "$tmp/checks"
    echo abc1234 > "$tmp/head"
    : > "$tmp/summary"
    : > "$tmp/output"
    : > "$tmp/gh-calls"
    : > "$tmp/sleeps"

    (
        cd "$tmp" || exit 99
        PATH="$tmp/bin:$PATH" \
        GITHUB_STEP_SUMMARY="$tmp/summary" \
        GITHUB_OUTPUT="$tmp/output" \
        PR_NUMBER=90 \
        GITHUB_REPOSITORY=o/r \
        UPDATE_TYPE=version-update:semver-major \
        REQUIRED_CHECKS='image quality tests browser' \
        STUB_PLAN="$tmp/plan" \
        GH_CHECKS="$tmp/checks" \
        GH_HEAD="$tmp/head" \
        GH_CALLS="$tmp/gh-calls" \
        SLEEP_CALLS="$tmp/sleeps" \
        bash -e "$tmp/gate.sh"
    ) > "$tmp/log" 2>&1
    gate_status=$?
}

# The step bodies, once, so every case runs the same text the runner would.
printf '%s\n' "$gate_body" > "$tmp/gate.sh"
printf '%s\n' "$merge_body" > "$tmp/merge.sh"

printf 'dependabot-automerge-step: %s\n' "$workflow"

# -- a wait, then a refusal: green job, summary, no merge ---------------------
run_gate '10|wait|the gate has not concluded yet
20|refuse|semver-major: a major bump needs a person to read it' \
    'image:pass
browser:pending'

if [ "$gate_status" -eq 0 ]; then
    ok 'wait then refuse exits 0' 'the refusal is a decision, not a failure'
else
    bad 'wait then refuse exits 0' "exited $gate_status; log: $(tail -3 "$tmp/log" | tr '\n' ' ')"
fi

if [ "$(wc -l < "$tmp/sleeps")" -eq 1 ]; then
    ok 'the loop waits exactly once' "$(cat "$tmp/sleeps")"
else
    bad 'the loop waits exactly once' "slept $(wc -l < "$tmp/sleeps") times"
fi

if grep -q 'decision | \*\*`refuse`\*\*' "$tmp/summary"; then
    ok 'the summary carries the refuse verdict' 'a person can read why'
else
    bad 'the summary carries the refuse verdict' "summary: $(tr '\n' ' ' < "$tmp/summary")"
fi

if grep -q 'semver-major' "$tmp/summary"; then
    ok 'the summary carries the reason' 'declined because of the major bump'
else
    bad 'the summary carries the reason' "summary: $(tr '\n' ' ' < "$tmp/summary")"
fi

if grep -qx 'decision=refuse' "$tmp/output" && grep -qx 'head=abc1234' "$tmp/output"; then
    ok 'GITHUB_OUTPUT is written before the exit' "$(tr '\n' ' ' < "$tmp/output")"
else
    bad 'GITHUB_OUTPUT is written before the exit' "$(tr '\n' ' ' < "$tmp/output")"
fi

# -- an allow: straight through, no wait -------------------------------------
run_gate '0|allow|semver-patch Dependabot update; every required check concluded successfully' \
    'image:pass
quality:pass
tests:pass
browser:pass'

if [ "$gate_status" -eq 0 ] && grep -qx 'decision=allow' "$tmp/output"; then
    ok 'allow proceeds to the merge step' "exit $gate_status, $(tr '\n' ' ' < "$tmp/output")"
else
    bad 'allow proceeds to the merge step' "exit $gate_status, $(tr '\n' ' ' < "$tmp/output")"
fi

if [ ! -s "$tmp/sleeps" ]; then
    ok 'allow does not wait' 'no sleep'
else
    bad 'allow does not wait' "$(tr '\n' ' ' < "$tmp/sleeps")"
fi

# -- a crash: not a verdict, so loud -----------------------------------------
run_gate '2|error|the script broke' 'image:pass'

if [ "$gate_status" -ne 0 ]; then
    ok 'a non-verdict exit still fails the job' "exit $gate_status"
else
    bad 'a non-verdict exit still fails the job' 'exit 0: a broken decision script passed as a decision'
fi

if grep -q 'decision | \*\*`error`\*\*' "$tmp/summary" && grep -q '::error::' "$tmp/log"; then
    ok 'a crash is reported as an error' 'summary and annotation agree'
else
    bad 'a crash is reported as an error' "summary: $(tr '\n' ' ' < "$tmp/summary")"
fi

# -- the merge is reached only on allow --------------------------------------
# GitHub runs a step when its `if:` holds; the `if:` here is the one in the workflow.
run_merge() {
    printf 'decision=%s\nhead=abc1234\n' "$1" > "$tmp/output"
    : > "$tmp/gh-calls"
    : > "$tmp/merge-output"

    if [ "$merge_if" != "steps.gate.outputs.decision == 'allow'" ]; then
        merge_status=98
        return
    fi

    if [ "$1" != allow ]; then
        merge_status=97   # the step is skipped, which is the whole point
        return
    fi

    (
        cd "$tmp" || exit 99
        PATH="$tmp/bin:$PATH" \
        GH_TOKEN=stub \
        GITHUB_OUTPUT="$tmp/merge-output" \
        PR_NUMBER=90 \
        GITHUB_REPOSITORY=o/r \
        HEAD_SHA=abc1234 \
        GH_CALLS="$tmp/gh-calls" \
        GH_CHECKS=/dev/null \
        GH_HEAD=/dev/null \
        bash -e "$tmp/merge.sh"
    ) > "$tmp/merge-log" 2>&1
    merge_status=$?
}

run_merge allow

if [ "$merge_status" -eq 0 ] && grep -q '^gh pr merge 90 --repo o/r --squash --match-head-commit abc1234$' "$tmp/gh-calls"; then
    ok 'allow runs the merge, pinned to the judged head' "$(grep '^gh pr merge' "$tmp/gh-calls")"
else
    bad 'allow runs the merge, pinned to the judged head' "exit $merge_status, calls: $(tr '\n' ' ' < "$tmp/gh-calls")"
fi

run_merge refuse

if [ "$merge_status" -eq 97 ] && [ ! -s "$tmp/gh-calls" ]; then
    ok 'refuse never reaches the merge' "the step's if: is $merge_if"
else
    bad 'refuse never reaches the merge' "status $merge_status, calls: $(tr '\n' ' ' < "$tmp/gh-calls")"
fi

printf 'dependabot-automerge-step: %d of %d cases passed\n' "$((cases - failures))" "$cases"

[ "$failures" -eq 0 ]
