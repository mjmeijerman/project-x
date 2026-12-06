# 10. Redis without a password, on a network nothing else may join

- **Status:** Accepted
- **Date:** 2026-12-05
- **Deciders:** Mark Meijerman

## Context

`PW-08` (Low, from the pentest in `docs/security/README.md`): the shipped stack runs
`redis:7-alpine` with no `requirepass`, and that one Redis holds sessions, the cache and
the queue. Anybody who can reach port 6379 reads every session there is, and can write into
the queue the workers drain.

Reaching it is the whole question. In `deploy/docker-compose.prod.yml` Redis publishes no
port: it has no `ports:` entry at all, so it listens on the compose network and nowhere
else. The application container publishes on `127.0.0.1:8095` and nothing more. There is no
route from outside to 6379 - not from the internet, not from the host. What the finding
needs is a second container on that network, and a second container on that network is
already somebody who can read `DB_PASSWORD` out of the environment of the app it sits next
to. A password on Redis would be a second lock on the inside of a door.

The cost of the alternative is not zero either: a password is a value in the vault, a value
in the environment of four services, a rotation that restarts them, and a failure mode where
Horizon and the app disagree and every queued mail quietly stops. It buys nothing against
the threat that is actually reachable - an attacker on the internet, who has to get through
nginx and a login first.

## Decision

Redis stays unauthenticated in the shipped compose, and it stays unpublished: no `ports:`
entry on the `redis` service, ever. Isolation is the compose network, not a password.

Anything of these three changes the decision, and the change is `--requirepass` plus the
password in the vault, in one pull request:

1. Redis publishes a port, or joins a network another service shares (`networks:` on the
   redis service, or a second compose project pointed at the same network).
2. A second service co-tenants the stack that does not need the database - a metrics
   exporter, a debug sidecar, a customer-supplied container.
3. Sessions move out of Redis into the database, in which case the Redis that remains holds
   only cache and queue, and the finding drops to Info rather than being fixed.

Measured by: `APP_PORT=8095 docker compose -f deploy/docker-compose.prod.yml config` shows no `ports`
for `redis`, and `docker inspect` on the running container lists one network. A reviewer
runs both; there is no test, because the property is a compose file and the gate already
parses it.

## Consequences

Easier: four services share one Redis with no secret to rotate, and a lost password cannot
stop the queue. The password-less default is also what every `docker run redis` tutorial
does, so nothing surprises a reader.

Harder: the boundary is a file, not a secret. A reviewer of a future compose change has to
notice a `ports:` line added to Redis, and nothing in the test suite will fail. That is
why the trigger is written above rather than assumed.
