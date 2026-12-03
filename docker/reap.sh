#!/usr/bin/env bash
# Housekeeping for the loop: remove what finished work left behind, and nothing else.
#
# Three things pile up on a machine that cuts a worktree per change and boots two
# compose stacks per gate run, and all three are invisible until the disk is full or
# a port is taken:
#
#   1. a compose project whose checkout is gone. Its containers, its database and its
#      seven volumes stay, because `docker compose down` needs the directory that
#      `docker compose up` ran in, and that directory is exactly what was deleted.
#   2. a worktree whose branch was merged, or whose branch no longer exists. The
#      registration stays in .git/worktrees and the files stay on disk.
#   3. the docker layer cache and dangling images, which grow with every rebuild and
#      are never pruned by anything.
#
# What makes this safe on a machine with live stacks:
#
#   - a compose project is removed only when the working directory it recorded is
#     *missing*. A stack that is merely stopped still has its directory, so it is
#     kept, and nothing is ever removed by name pattern or by age.
#   - a worktree is removed only when its branch is merged into MAIN_BRANCH or its
#     branch ref is gone, and its working tree is clean and it is not the checkout
#     this ran in. A dirty worktree is reported, not touched: its files are the only
#     copy of that work.
#   - pruning is bounded and never `-a`: build cache older than
#     BUILD_CACHE_KEEP_DAYS (7) days, dangling images only, and the shared layer
#     cache directory is dropped whole only after nothing has written to it for
#     BUILD_CACHE_KEEP_DAYS. No volume of a project that still has a directory is
#     ever deleted, and `docker system prune` is not used at all.
#   - it is a dry run unless REAP=yes, the same shape as `make fresh FRESH=yes`: the
#     list of what it found is the useful half, and reading it before removing is
#     free.
#
# Usage:
#   docker/reap.sh            # list everything it would remove
#   REAP=yes docker/reap.sh   # remove it
set -euo pipefail

REAP="${REAP:-no}"
MAIN_BRANCH="${MAIN_BRANCH:-main}"
BUILDX_CACHE_DIR="${BUILDX_CACHE_DIR:-${XDG_CACHE_HOME:-$HOME/.cache}/vakproef/buildx}"
BUILD_CACHE_KEEP_DAYS="${BUILD_CACHE_KEEP_DAYS:-7}"

found=0
removed=0

# act CMD...: print the command, run it only when REAP=yes, and count it.
act() {
    found=$((found + 1))
    if [ "${REAP}" = yes ]; then
        echo "  removing: $*"
        if "$@" >/dev/null 2>&1; then
            removed=$((removed + 1))
        else
            echo "  reap: '$*' failed; leaving it for the next run" >&2
        fi
    else
        echo "  would remove: $*"
    fi
}

keep() {
    echo "  keeping: $*"
}

if [ "${REAP}" = yes ]; then
    echo "reap: acting (REAP=yes)"
else
    echo "reap: dry run; rerun as 'make reap REAP=yes' to remove what is listed"
fi

# ---------------------------------------------------------------------------
# 1. compose projects whose checkout is gone
# ---------------------------------------------------------------------------
echo
echo "reap: compose projects with a missing working directory"

# One line per project: name, recorded working directory. Containers are the
# authority; volumes are added because a project that was brought down partially can
# leave volumes behind with no container left to name the directory.
while IFS=$'\t' read -r project dir; do
    [ -n "${project}" ] || continue
    if [ -z "${dir}" ]; then
        keep "${project}: no recorded working directory, so it cannot be proven abandoned"
        continue
    fi
    if [ -d "${dir}" ]; then
        keep "${project}: ${dir} still exists"
        continue
    fi

    containers="$(docker ps -aq --filter "label=com.docker.compose.project=${project}" || true)"
    volumes="$(docker volume ls -q --filter "label=com.docker.compose.project=${project}" || true)"
    networks="$(docker network ls -q --filter "label=com.docker.compose.project=${project}" || true)"

    echo "  ${project}: its working directory ${dir} is gone"
    # Word splitting into the argument list is intended: these are id lists.
    # shellcheck disable=SC2086
    [ -z "${containers}" ] || act docker rm -f ${containers}
    # shellcheck disable=SC2086
    [ -z "${volumes}" ] || act docker volume rm -f ${volumes}
    # shellcheck disable=SC2086
    [ -z "${networks}" ] || act docker network rm ${networks}
done < <(
    {
        docker ps -a --format '{{.Label "com.docker.compose.project"}}	{{.Label "com.docker.compose.project.working_dir"}}'
        docker volume ls --format '{{.Label "com.docker.compose.project"}}	{{.Label "com.docker.compose.project.working_dir"}}'
    } | awk -F'\t' '$1 != "" && $2 != "" {print $1 "\t" $2}' | sort -u
)

# compose_project DIR: the project name the Makefile would give this checkout.
# Same derivation as `CHECKOUT` there, so a stack a worktree started is found again
# after the fact - there is no other record of it than the directory's name.
compose_project() {
    basename "$1" | tr 'A-Z' 'a-z' | sed 's/[^a-z0-9_.-]/-/g'
}

# ---------------------------------------------------------------------------
# 2. worktrees whose branch is merged, or gone
# ---------------------------------------------------------------------------
echo
echo "reap: worktrees whose branch is merged into ${MAIN_BRANCH} or no longer exists"

ROOT="$(git rev-parse --show-toplevel)"
CURRENT="$(cd "${ROOT}" && pwd -P)"
# git lists the main worktree first, and it is never a candidate: it is the checkout a
# person works in, and its branch is `main`, so "merged into main" would match it.
MAIN_WORKTREE="$(git -C "${ROOT}" worktree list --porcelain | awk '/^worktree /{print $2; exit}')"

# A registration for a directory that no longer exists is free to drop: it cannot
# lose any file, only a dangling entry in .git/worktrees.
while read -r path; do
    [ -n "${path}" ] || continue
    git -C "${ROOT}" worktree prune
    echo "  ${path}: directory is gone; the registration was pruned"
    found=$((found + 1))
done < <(git -C "${ROOT}" worktree list --porcelain | awk '/^worktree /{p=$2} /^prunable/{print p}' | sort -u)

git -C "${ROOT}" worktree list --porcelain |
    awk 'BEGIN { RS = "" ; FS = "\n" }
         {
             path = ""; branch = ""; locked = 0
             for (i = 1; i <= NF; i++) {
                 if ($i ~ /^worktree /) { sub(/^worktree /, "", $i); path = $i }
                 else if ($i ~ /^branch /) { sub(/^branch refs\/heads\//, "", $i); branch = $i }
                 else if ($i == "locked" || $i ~ /^locked /) { locked = 1 }
             }
             # A pipe and not a tab: IFS treats a tab as whitespace and collapses
             # two of them, which silently shifted an empty branch into the next field.
             print path "|" branch "|" (locked ? "locked" : "no")
         }' |
    while IFS='|' read -r path branch locked; do
        [ -n "${path}" ] || continue
        real="$(cd "${path}" 2>/dev/null && pwd -P || printf '%s' "${path}")"
        if [ "${real}" = "${CURRENT}" ] || [ "${real}" = "${MAIN_WORKTREE}" ]; then
            keep "${path}: this is the main checkout or the one reap runs in"
            continue
        fi
        if [ "${branch}" = "${MAIN_BRANCH}" ]; then
            keep "${path}: ${branch} is the main branch itself"
            continue
        fi
        if [ "${locked}" = locked ]; then
            keep "${path}: locked"
            continue
        fi
        if [ -z "${branch}" ]; then
            keep "${path}: detached HEAD, no branch to judge"
            continue
        fi
        if [ ! -d "${path}" ]; then
            continue
        fi
        if ! git -C "${ROOT}" show-ref --verify --quiet "refs/heads/${branch}"; then
            state=gone
        elif git -C "${ROOT}" merge-base --is-ancestor "refs/heads/${branch}" "refs/heads/${MAIN_BRANCH}" 2>/dev/null; then
            state=merged
        else
            keep "${path}: ${branch} is not merged into ${MAIN_BRANCH}"
            continue
        fi
        if [ -n "$(git -C "${path}" status --porcelain 2>/dev/null)" ]; then
            keep "${path}: ${branch} is ${state}, but the worktree has uncommitted changes"
            continue
        fi

        echo "  ${path}: ${branch} is ${state}"

        # A worktree's stack is named after its directory, so it can only be brought
        # down while the directory still exists. Volumes included: the database of a
        # checkout nobody will open again is exactly the disk usage this is for, and
        # `down -v` removes it by project label, not by name or by age.
        checkout="$(compose_project "${path}")"

        for project in "vakproef-${checkout}" "vakproef-${checkout}-test"; do
            if [ -n "$(docker ps -aq --filter "label=com.docker.compose.project=${project}" 2>/dev/null)" ] ||
               [ -n "$(docker volume ls -q --filter "label=com.docker.compose.project=${project}" 2>/dev/null)" ]; then
                act docker compose -p "${project}" -f "${path}/docker/compose.yml" down -v --remove-orphans
            fi
        done

        act git -C "${ROOT}" worktree remove "${path}"
        if [ "${state}" = merged ]; then
            # -d refuses a branch that is not merged into its upstream; the state was
            # just proven, so this cannot lose a commit.
            act git -C "${ROOT}" branch -d "${branch}"
        fi
    done

# ---------------------------------------------------------------------------
# 3. bounded cache and image pruning
# ---------------------------------------------------------------------------
echo
echo "reap: cache and images, bounded to ${BUILD_CACHE_KEEP_DAYS} days and to dangling images"

# `until=` is a floor, not a ceiling: everything older than the bound may go, nothing
# newer is touched. `-a` is not used anywhere here.
# `until=` is a Go duration: "168h", not "7d" ("unknown unit d in duration").
KEEP_HOURS="$(( BUILD_CACHE_KEEP_DAYS * 24 ))h"
if docker buildx version >/dev/null 2>&1; then
    act docker buildx prune --force --filter "until=${KEEP_HOURS}"
fi
act docker builder prune --force --filter "until=${KEEP_HOURS}"
act docker image prune --force --filter "dangling=true"

# The shared layer cache from docker/buildx-build.sh. Deleting single blobs would
# leave its index pointing at nothing, so the directory goes whole - and only when
# nothing in it has been written to for the whole keep window.
if [ -d "${BUILDX_CACHE_DIR}" ]; then
    if [ -n "$(find "${BUILDX_CACHE_DIR}" -type f -newermt "-${BUILD_CACHE_KEEP_DAYS} days" -print -quit 2>/dev/null)" ]; then
        keep "${BUILDX_CACHE_DIR}: written to within ${BUILD_CACHE_KEEP_DAYS} days ($(du -sh "${BUILDX_CACHE_DIR}" 2>/dev/null | cut -f1))"
    else
        act rm -rf "${BUILDX_CACHE_DIR}"
    fi
else
    keep "${BUILDX_CACHE_DIR}: does not exist yet"
fi

echo
if [ "${REAP}" = yes ]; then
    echo "reap: ${removed} of ${found} item(s) removed"
else
    echo "reap: ${found} item(s) found; nothing removed (dry run)"
fi
