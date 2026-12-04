# The browser journey's container, built once instead of installed nine times.
#
# `make e2e` runs one spec file per invocation, each from its own seeded instance, so
# the service that runs Playwright starts once per spec. The old service installed
# @playwright/test from the network in its command, which meant nine downloads per run
# and a first-run cost in CI that grew with every spec added.
#
# So the install is a layer. The base is the same Playwright image the service used
# (its browsers are in it, and the library version has to match them), and the package
# sits at a fixed path outside the checkout. The service mounts the checkout at /e2e, so
# it symlinks that one directory into /e2e/node_modules at start: a spec that
# `import { test } from '@playwright/test'` then resolves through the seam, and nothing
# is copied or installed.
FROM mcr.microsoft.com/playwright:v1.56.0-noble

# The version is the image's own: the browsers and the library cannot drift apart.
RUN mkdir -p /opt/e2e \
    && cd /opt/e2e \
    && npm init -y >/dev/null \
    && npm install --no-audit --no-fund --no-package-lock @playwright/test@1.56.0 \
    && chmod -R a+rX /opt/e2e

ENV NODE_PATH=/opt/e2e/node_modules
