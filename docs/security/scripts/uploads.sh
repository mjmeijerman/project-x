#!/usr/bin/env bash
# The panel's upload path, in a browser: tests/e2e/pentest.spec.ts against instance A.
#
#   uploads.sh
#
# The spec is copied out of the checkout into the container before it runs, so a
# throwaway node_modules never lands in the repository, and the copy is made from the
# file in this commit - the thing that runs is the thing that was reviewed.
#
# The browser image is the one docker/compose.test.yml already pins for `make e2e`.
set -euo pipefail

here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
repo=$(cd "$here/../../.." && pwd)
image=${PLAYWRIGHT_IMAGE:-mcr.microsoft.com/playwright:v1.56.0-noble}

if [ -f "$here/.stack.env" ]; then
    # shellcheck disable=SC1090
    . "$here/.stack.env"
fi

docker run --rm \
    --network vakproef-pentest \
    -v "$repo/tests/e2e:/src:ro" \
    -e APP_URL=http://nginx \
    -e PENTEST_ADMIN_EMAIL="${PENTEST_ADMIN_EMAIL:-admin@markmeijerman.eu}" \
    ${PENTEST_ADMIN_TOTP:+-e PENTEST_ADMIN_TOTP} \
    --entrypoint sh "$image" -c '
        set -e
        mkdir -p /e2e && cp -r /src/. /e2e/ && cd /e2e
        npm install --no-save --no-package-lock @playwright/test@1.56.0 >/dev/null 2>&1
        npx playwright test pentest.spec.ts "$@"
    ' sh "$@"
