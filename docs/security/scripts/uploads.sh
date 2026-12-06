#!/usr/bin/env bash
# The panel's upload path, in a browser: docs/security/scripts/uploads/pentest.spec.ts
# against instance A of the pentest stack.
#
#   ./uploads.sh                 # every test
#   ./uploads.sh -g "cropper"    # one of them
#
# The folder is copied into the container before it runs, so a throwaway node_modules
# never lands in the repository, and the copy is made from the files in this commit - the
# thing that runs is the thing that was reviewed. The browser image is the one
# docker/compose.test.yml already pins for `make e2e`.
set -euo pipefail

here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
image=${PLAYWRIGHT_IMAGE:-mcr.microsoft.com/playwright:v1.56.0-noble}

# The demo admin's key is derived by the application (DemoTwoFactor::keyFor), not copied
# here: one rule, one place, and a test that cannot drift from it.
totp_key=$("$here/stack.sh" exec php -r 'require "/var/www/html/vendor/autoload.php"; echo Vakproef\Shared\Infrastructure\Account\DemoTwoFactor::keyFor("admin@markmeijerman.eu");' | tail -1)

if [ -z "$totp_key" ]; then
    echo "uploads.sh: could not read the demo admin's second factor; is the stack up?" >&2
    exit 1
fi

# --network host and the instance's published address, not `--network vakproef-pentest`
# and http://nginx: since PW-12 every URL the application generates is pinned to APP_URL,
# so a browser that reaches the instance under another name is redirected to one it
# cannot resolve ("chrome-error://chromewebdata"), and this journey would fail for a
# reason that has nothing to do with uploads. APP_URL here is PENTEST_A from lib.py's
# environment - the same address every other script uses.
docker run --rm \
    --network host \
    -v "$here/uploads:/src:ro" \
    -e APP_URL="${PENTEST_A:-http://127.0.0.1:3420}" \
    -e PENTEST_ADMIN_EMAIL="${PENTEST_ADMIN_EMAIL:-admin@markmeijerman.eu}" \
    -e PENTEST_ADMIN_TOTP="$totp_key" \
    -e PENTEST_INSTANCE="${PENTEST_INSTANCE:-vakproef1}" \
    --entrypoint sh "$image" -c '
        set -e
        mkdir -p /e2e && cp -r /src/. /e2e/ && cd /e2e
        npm install --no-save --no-package-lock @playwright/test@1.56.0 >/dev/null 2>&1
        npx playwright test "$@"
    ' sh "$@"
