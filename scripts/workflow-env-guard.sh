#!/usr/bin/env bash
# Fail when a workflow step uses an environment variable that nothing set.
#
# Why this exists: run 46940809148 failed at 27 s, before the gate had judged any
# code, because the GHCR login ended on an EOF and the later "What the layer cache
# holds now" step read CACHE_REPO, which the login-dependent step before it had never
# written. The build was fine; a variable that only exists when another step
# succeeded made the gate red. Shells do not complain about that (without set -u);
# it shows up as an empty value in a log nobody reads until the run is already red.
#
# The rule this enforces, per `run:` block:
#   every $VARIABLE used must be set by that step's `env:`, by the job's or the
#   workflow's `env:`, earlier in the same block (an assignment, a `for` loop, a
#   `read`), or written to $GITHUB_ENV by an *earlier* step.
#
# Deliberately narrow, so it cannot cry wolf:
#   - only UPPERCASE names are checked; `$repo` and `$target` are locals and stay a
#     matter for shellcheck;
#   - nothing inside single quotes is expanded by the shell, so it is not checked;
#   - $1, $@, $?, $((...)) and ${#x} are not names and are ignored;
#   - GITHUB_*, RUNNER_* and ACTIONS_* are provided by the runner.
#
# Usage: scripts/workflow-env-guard.sh [file.yml ...]   (default: .github/workflows)
set -euo pipefail

if [ "$#" -gt 0 ]; then
    files=("$@")
else
    files=(.github/workflows/*.yml)
fi

status=0
for file in "${files[@]}"; do
    [ -f "${file}" ] || continue
    if ! awk -v file="${file}" -f /dev/stdin "${file}" <<'AWK'; then
function is_upper(name) {
    return name ~ /^[A-Z][A-Z0-9_]*$/
}

function is_runner_provided(name) {
    if (name ~ /^(GITHUB|RUNNER|ACTIONS)_/) return 1
    return name in base_env
}

# report(line, name, text) - one finding per line and variable.
function report(lineno, name, text) {
    if (reported[lineno SUBSEP name]++) return
    problems++
    printf "%s:%d: $%s is not set by this step, the job, the workflow, or an earlier $GITHUB_ENV write\n", file, lineno, name
    printf "    %s\n", text
}

# note_github_env(text) - remember names a block writes to $GITHUB_ENV, so later
# steps may read them.
function note_github_env(text,    m, rest, name) {
    rest = text
    while (match(rest, /"[A-Za-z_][A-Za-z0-9_]*(=|<<)/)) {
        m = substr(rest, RSTART + 1, RLENGTH - 2)
        sub(/(=|<<)$/, "", m)
        exported[m] = 1
        rest = substr(rest, RSTART + RLENGTH)
    }
}

# note_assignments(text) - names this block sets itself.
function note_assignments(text,    rest, name) {
    rest = text
    while (match(rest, /(^|[ ;(])(export |local |readonly |declare -x )?[A-Z][A-Z0-9_]*=/)) {
        name = substr(rest, RSTART, RLENGTH)
        sub(/.*[ ;(]/, "", name)
        sub(/^(export |local |readonly |declare -x )/, "", name)
        sub(/=$/, "", name)
        assigned[name] = 1
        rest = substr(rest, RSTART + RLENGTH)
    }
    rest = text
    while (match(rest, /(for|read -r|read)[ ]+[A-Z][A-Z0-9_]*/)) {
        name = substr(rest, RSTART, RLENGTH)
        sub(/^for[ ]+/, "", name)
        sub(/^read( -r)?[ ]+/, "", name)
        assigned[name] = 1
        rest = substr(rest, RSTART + RLENGTH)
    }
}

# check_uses(lineno, text) - every uppercase $NAME that nothing set.
function check_uses(lineno, text,    rest, name) {
    rest = text
    # The shell does not expand inside single quotes.
    gsub(/'[^']*'/, "", rest)
    gsub(/\\\$/, "", rest)
    while (match(rest, /\$\{?[A-Za-z_][A-Za-z0-9_]*/)) {
        name = substr(rest, RSTART, RLENGTH)
        sub(/^\$\{?/, "", name)
        if (is_upper(name) && !(name in assigned) && !(name in env_declared) && !(name in exported) && !is_runner_provided(name)) {
            report(lineno, name, text)
        }
        rest = substr(rest, RSTART + RLENGTH)
    }
}

BEGIN {
    split("CI HOME PATH USER LOGNAME LANG TZ SHELL PWD OLDPWD IFS TMPDIR TERM", tmp, " ")
    for (i in tmp) base_env[tmp[i]] = 1
    depth = 0
    in_block = 0
    block_indent = -1
    problems = 0
}

{
    line = $0
    match(line, /^ */)
    indent = RLENGTH
    is_blank = (line ~ /^[ ]*$/)

    if (in_block) {
        if (is_blank || indent > block_indent) {
            note_assignments(line)
            check_uses(NR, line)
            if (line ~ /GITHUB_ENV/) note_github_env(line)
            next
        }
        in_block = 0
    }

    # An `env:` mapping: every `NAME:` inside it is declared, in this or a later step
    # (a job's or the workflow's env covers all of its steps).
    if (line ~ /^[ ]*env:[ ]*$/) {
        env_indent[++depth] = indent
        next
    }
    while (depth > 0 && indent <= env_indent[depth] && !is_blank) {
        depth--
    }
    if (depth > 0) {
        if (match(line, /^[ ]+[A-Za-z_][A-Za-z0-9_]*:/)) {
            name = substr(line, RSTART, RLENGTH)
            gsub(/^[ ]+|:$/, "", name)
            env_declared[name] = 1
        }
        next
    }

    # A `run:` key, either a block (`run: |`) or a one-liner (`run: make up`).
    if (match(line, /^[ ]*(- )?run:/)) {
        prefix = substr(line, RSTART, RLENGTH)
        body = substr(line, RSTART + RLENGTH)
        block_indent = indent
        if (body ~ /^[ ]*[|>]/) {
            in_block = 1
            next
        }
        note_assignments(body)
        check_uses(NR, body)
        if (body ~ /GITHUB_ENV/) note_github_env(body)
        next
    }
}

END {
    exit (problems > 0 ? 1 : 0)
}
AWK
        status=1
        echo "workflow-env-guard: ${file} reads a variable nothing set" >&2
    fi
done

if [ "${status}" -eq 0 ]; then
    echo "workflow-env-guard: every variable in every workflow step is set before it is read"
fi

exit "${status}"
