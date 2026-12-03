#!/usr/bin/env bash
# The body gate, before a pull request goes out: `make pr-check BODY=<file>`.
#
# Why this exists: the working agreement asks a pull request body for a mission, a review
# tier and what happened to the tests, and nothing read them, so the reviewer carried three
# rules in their head and a body went out as prose. This reads them instead: seconds, no
# container, and one line saying what is missing rather than a review comment an hour later.
#
# The one cross-check the text cannot make for the author is the diff: a body says Low and
# the branch edits the gate, the image or the deploy material, and only `git` can see that.
# Such a branch is High whatever the body claims.
#
# Usage: make pr-check BODY=docs/pr-body.md
set -euo pipefail

# Paths this repository treats as High whatever the body says: the quality gate itself, the
# container and deploy material, and this file. A tier is a claim about how much reading a
# diff needs; a change to how changes are checked is never a low one.
high_paths='^(\.github/|docker/|deploy/|scripts/|Makefile|AGENTS\.md|phpstan\.neon|pint\.json)'

body=${BODY:-}
if [ -z "$body" ]; then
    echo "pr-check: usage: make pr-check BODY=<file>" >&2
    exit 2
fi

if [ ! -f "$body" ]; then
    echo "pr-check: $body does not exist" >&2
    exit 2
fi

fail() {
    printf 'pr-check: %s\n' "$*" >&2
    exit 1
}

field() {
    # The first line that starts with "<field>: ", with the field name stripped.
    grep -m1 -E "^$1: " "$body" | sed -E "s/^$1: *//" || true
}

mission=$(field Mission)
if [ "${#mission}" -lt 20 ]; then
    fail "the body needs a literal 'Mission:' line of 20+ characters (found ${#mission})"
fi

tier=$(field 'Review tier' | tr '[:upper:]' '[:lower:]' | cut -d' ' -f1 | tr -d ',.')
case "$tier" in
low | medium | high) ;;
*) fail "the body needs 'Review tier: Low|Medium|High', found '$(field 'Review tier')'" ;;
esac

test_change=$(field 'Test change')
[ -n "$test_change" ] || fail "the body needs 'Test change: <what the tests now prove>', or 'Test change: none — <why>'"

if command -v git >/dev/null 2>&1 && git rev-parse --git-dir >/dev/null 2>&1; then
    base=$(git merge-base HEAD origin/main 2>/dev/null || true)
    if [ -n "$base" ]; then
        gate=$(git diff --name-only "$base"...HEAD | grep -E "$high_paths" || true)
        if [ -n "$gate" ] && [ "$tier" != "high" ]; then
            fail "this diff touches a path that is always High, so the tier cannot be $tier:
$gate"
        fi
    fi
fi

printf 'pr-check: %s — mission, tier (%s) and test change are all there\n' "$body" "$tier"
