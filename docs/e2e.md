# The browser suite

`make e2e` runs the Playwright specs in `tests/e2e/` against the test stack. It
needs no host browser: the tests run in the Playwright image, in the compose
project `vakproef-<checkout>-test`, next to their own MariaDB, mail catcher and
nginx.

## One spec, or all of them

```
make e2e                                  # every spec, one invocation each
make e2e SPEC=cropper                     # tests/e2e/cropper.spec.ts only
make e2e SPEC=cropper.spec.ts             # the same file, spelled out
```

`SPEC` is a file name in `tests/e2e`, with or without the `.spec.ts` suffix.
Anything else - an unknown name, or a path such as `tests/e2e/cropper.spec.ts` -
stops before a container starts and lists the specs that do exist: a typo costs a
sentence, not a stack start-up and Playwright's "No tests found".

The name is resolved in the `Makefile` and handed to the service as `E2E_SPEC`,
which the compose command appends to `npx playwright test`. Nothing in a recipe
applies a make function to a shell variable: `$(notdir $spec)` returns the literal
`$spec`, because the argument has no slash, and the container then gets a path that
does not exist inside `/e2e`.

## Why one spec per invocation

Every spec file gets its own seeded instance: `migrate:fresh`, the demo admin,
`E2eSeeder`, the outbox relays. Two specs in one run share a schema, a mail
catcher and one throttle bucket per client, so the second one inherits the first
one's spent thirty-second code, stale mail and ten POSTs inside a minute. Those
are the harness's artefacts, and a fixture-free reseed costs a few seconds.

The two-factor pages are the reason the cache store is `database` in
`docker/compose.test.yml`: the pending sign-in, the mailed code and the spent TOTP
step have to survive from the POST that starts a sign-in to the GET that asks for
the code, and the array driver forgets them when the request ends.

## Reading a failure

One failure is the harness and not the page: `No logo file field on this page.` means the
compiled assets are missing. The panel builds its file uploader from them, and a stack whose
`public/build` volume has never seen `npm run build` renders no input at all. `make e2e`
builds them when the manifest is missing; `make ci-full` has done it long before.

Playwright writes `tests/e2e/test-results/` and a trace next to the spec; the
container runs as the checkout's uid, so those files are removable. The stack is
left up on purpose - `make test-logs`, and `make mail` to read the newest message
the catcher caught.

## Ports

The test stack publishes nothing except the mail catcher's web UI, on
`MAILPIT_TEST_PORT` (8026 by default) on loopback. So a run sits next to a
development stack on 8080, 3307, 6380 and 5173, and a second checkout sits next to
both. A machine running several workers gives each its own range through
`APP_PORT`, `MARIADB_PORT`, `REDIS_PORT`, `VITE_PORT`, `MAILPIT_PORT` and
`MAILPIT_TEST_PORT`.

## Two gates at the same time

`docker/smoke-prod.sh` - the production-image boot, `make smoke` - used to pin its
throwaway network to `172.31.199.0/24`, which made it a machine-wide lock: a second
run at the same time died on `Pool overlaps`, for as long as a killed run's network
survived. It asks the daemon for a network now and prints the address space it got,
and the second app container's address is read back from `docker inspect` instead of
being requested: the test is that nginx follows the *name* to a new address, so the
address only has to differ, not be known. `SMOKE_SUBNET=10.77.0.0/24` pins a range
again for a machine that wants one.

A pinned range cannot be checked against the daemon's own pools: Docker hands out
`/16` blocks from `172.17.0.0/16` up, and a test stack that took `172.31.0.0/16`
swallowed the old fixed subnet whole. Two `make smoke` runs at the same time now get
two different address spaces and both pass.
