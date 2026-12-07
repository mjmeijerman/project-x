#!/usr/bin/env bash
# The decision behind Dependabot auto-merge, as one step that can be tested without
# GitHub: everything it needs arrives in the environment, everything it decides leaves on
# stdout, and it never reaches the network.
#
#   stdout  line 1: allow | wait | refuse
#           line 2: why, in words, for the run log
#   exit    0 allow, 10 wait, 20 refuse
#
# Inputs (all optional, all fail closed when missing):
#   AUTHOR           the pull request's author login, from the event
#   UPDATE_TYPE      dependabot/fetch-metadata's `update-type`, e.g.
#                    version-update:semver-patch
#   CHECKS           one `name:bucket` per line, as `gh pr checks --json name,bucket`
#                    prints it (pass, fail, pending, skipping, cancel)
#   REQUIRED_CHECKS  space separated check names that must all pass
#   GATE_SHA         the commit the gate's verdict is about
#   HEAD_SHA         the commit the pull request is on now
#
# Why it refuses instead of allowing anything it does not recognise: this word decides
# whether a commit lands on main, where a merge builds the production image and deploys
# both customers. An unknown update type, a required check that is missing, skipped or
# cancelled, or a verdict about a different commit is not a yes.
set -uo pipefail

author=${AUTHOR:-}
update_type=${UPDATE_TYPE:-}
checks=${CHECKS:-}
required=${REQUIRED_CHECKS:-image quality tests browser}
gate_sha=${GATE_SHA:-}
head_sha=${HEAD_SHA:-}

decide() {
    printf '%s\n%s\n' "$1" "$2"
    case "$1" in
        allow) exit 0 ;;
        wait) exit 10 ;;
        *) exit 20 ;;
    esac
}

# 1. Only the bot. The workflow's own `if:` already keeps human pull requests out of the
#    job; this is the same rule where it cannot be edited away by an event change.
if [ "$author" != 'dependabot[bot]' ]; then
    decide refuse "author is '${author:-<none>}', not dependabot[bot]: no automation merges this pull request"
fi

# 2. Patch and minor only. fetch-metadata's spelling, and only that spelling: a value
#    this script does not know is not an update it may merge.
case "$update_type" in
    version-update:semver-patch|version-update:semver-minor)
        size=${update_type#version-update:semver-}
        ;;
    version-update:semver-major)
        decide refuse "semver-major: a major bump needs a person to read it"
        ;;
    *)
        decide refuse "update type '${update_type:-<none>}' is not a patch or a minor: not merging what cannot be classified"
        ;;
esac

# 3. The gate's verdict has to be about the commit that would be merged. A push during
#    the run moves the head, and the checks then belong to a commit that is not this one.
if [ -n "$gate_sha" ] && [ -n "$head_sha" ] && [ "$gate_sha" != "$head_sha" ]; then
    decide refuse "the gate concluded about ${gate_sha}, the pull request is on ${head_sha}"
fi

# 4. Every required check, concluded, successfully. `gh pr checks` reports a check that
#    has not started as pending and one that never ran as skipping; neither is a pass.
for name in $required; do
    bucket=$(printf '%s\n' "$checks" | awk -F: -v wanted="$name" '$1 == wanted { print $2; exit }')

    case "$bucket" in
        pass)
            continue
            ;;
        ''|pending|queued|in_progress|waiting|expected)
            decide wait "the '${name}' check has not concluded yet"
            ;;
        skipping|skipped|neutral)
            decide refuse "the '${name}' check was ${bucket}: not a pass"
            ;;
        *)
            decide refuse "the '${name}' check concluded '${bucket}'"
            ;;
    esac
done

decide allow "semver-${size} Dependabot update; every required check concluded successfully ($required)"
