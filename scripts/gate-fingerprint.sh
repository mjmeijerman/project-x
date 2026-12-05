#!/usr/bin/env bash
# A gate step is skipped when nothing it is built from has changed since the last green one.
#
# Why: the production image and its smoke test, and the Vite build, are answers to their
# inputs - docker/, the lock files, resources/ and the Vite config. On a laptop those
# inputs change a few times a day and the gate runs a few dozen times an hour, so most of
# those runs rebuilt an image and booted it to learn that the same bytes still answer 200.
# The fingerprint is over the *tracked and untracked* files the step is built from, so an
# edit in the working tree counts and a build directory does not.
#
# What it is not: a way to skip a check that could have failed. A miss runs the step; a hit
# means this exact input set passed that step on this machine, and nothing but that input
# set can change the answer. A hit says so out loud, with the key, and the step's own log
# line is where a person finds out what ran and what did not. The CI pipeline shares no
# cache with a laptop: it runs every step on every pull request as it always did.
#
# Usage: ./scripts/gate-fingerprint.sh <name> <command ...>
#   GATE_CACHE_DIR overrides where the keys live (default: $XDG_CACHE_HOME/vakproef/gate).
set -euo pipefail

name="${1:?usage: gate-fingerprint.sh <name> <command ...>}"
shift

if [ "$#" -eq 0 ]; then
    echo "gate-fingerprint: $name has no command to run" >&2
    exit 2
fi

case "${name}" in
    image) inputs=(docker composer.json composer.lock package.json package-lock.json) ;;
    # deploy/ as well: the smoke test boots deploy/docker-compose.prod.yml and asks it
    # for the panel's assets (PW-13), so a change there can fail this step while every
    # input above is byte-identical.
    smoke) inputs=(docker deploy composer.json composer.lock package.json package-lock.json) ;;
    assets) inputs=(resources vite.config.js vite.config.ts package.json package-lock.json) ;;
    # The uid story is the image's entrypoint and the checkout's compose files: what it
    # proves cannot change while those are byte-identical.
    doctor-uid) inputs=(docker composer.json composer.lock) ;;
    *)
        echo "gate-fingerprint: ${name} has no input list; add one here" >&2
        exit 2
        ;;
esac

cache="${GATE_CACHE_DIR:-${XDG_CACHE_HOME:-${HOME}/.cache}/vakproef/gate}"
mkdir -p "${cache}"

key=$(git ls-files -co --exclude-standard -z -- "${inputs[@]}" \
    | xargs -0 sha256sum 2>/dev/null \
    | sha256sum | cut -c1-32)

if [ "$(cat "${cache}/${name}.key" 2>/dev/null || true)" = "${key}" ]; then
    echo "gate-fingerprint: ${name} skipped - its ${#inputs[@]} inputs are unchanged since the last green run (key ${key})"
    exit 0
fi

"$@"
status=$?

if [ "${status}" -eq 0 ]; then
    printf '%s' "${key}" > "${cache}/${name}.key"
fi

exit "${status}"
