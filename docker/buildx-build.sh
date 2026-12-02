#!/usr/bin/env bash
# Build one target of docker/Dockerfile with the layer cache that outlives a
# checkout.
#
# Why this file exists: `make ci` on a laptop builds two images, and the cache
# those builds write used to be whatever the current builder kept in memory. A new
# worktree, a pruned daemon or a fresh machine therefore paid for every layer
# again, while the same contents had already been built next door. The cache is now
# a directory outside every checkout, imported before the build and exported after
# it (mode=max, so the intermediate stages are cached too).
#
# Why it inspects the builder first: the "docker" driver that Docker Desktop
# selects by default cannot export a layer cache at all - `--cache-to type=local`
# does not degrade there, it fails the build ("Cache export is not supported for the
# docker driver"). Passing the flags unconditionally would ship exactly the kind of
# gate that goes red for a reason nobody can see. So the flags are added only when
# the builder can use them, and when it cannot the script says so in one line.
# BUILDX_BUILDER is honoured as docker buildx honours it, so CI's own builder (a
# docker-container one, with its own cache) is untouched.
#
# Usage: docker/buildx-build.sh <dev|prod> <tag> [extra buildx build arguments]
set -euo pipefail

TARGET="${1:?usage: buildx-build.sh <dev|prod> <tag> [extra buildx build arguments]}"
TAG="${2:?usage: buildx-build.sh <dev|prod> <tag> [extra buildx build arguments]}"
shift 2

# ${XDG_CACHE_HOME:-$HOME/.cache} and not the checkout: a cache inside the working
# tree would be rebuilt from scratch with every `git worktree add`, and it would have
# to be git-ignored, which is one more thing to get wrong.
CACHE_DIR="${BUILDX_CACHE_DIR:-${XDG_CACHE_HOME:-$HOME/.cache}/credentia/buildx}"

DRIVER="$(docker buildx inspect 2>/dev/null | awk '/^Driver:/{print $2; exit}' || true)"

CACHE_ARGS=()
case "${DRIVER}" in
    docker | '')
        # Say it once per build, on stderr, so it lands in the log next to the build
        # it is about instead of in a README nobody re-reads.
        echo "buildx-build: the '${DRIVER:-unknown}' driver cannot export a layer cache; building with the daemon's own cache. A docker-container builder (docker buildx create --driver docker-container) also uses ${CACHE_DIR}." >&2
        ;;
    *)
        mkdir -p "${CACHE_DIR}"
        CACHE_ARGS=(
            --cache-from "type=local,src=${CACHE_DIR}"
            --cache-to "type=local,dest=${CACHE_DIR},mode=max"
        )
        ;;
esac

echo "buildx-build: target ${TARGET} -> ${TAG} (driver ${DRIVER:-unknown}, ${#CACHE_ARGS[@]} cache flag pairs)"
exec docker buildx build --load -f docker/Dockerfile --target "${TARGET}" -t "${TAG}" "${CACHE_ARGS[@]}" "$@" .
