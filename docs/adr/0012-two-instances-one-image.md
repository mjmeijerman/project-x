# 12. Two instances on one host, deployed from one image by one workflow

- **Status:** Accepted
- **Date:** 2026-12-06
- **Deciders:** Mark Meijerman

## Context

Two customers go live on `vps1` as two separate instances (ADR-0004): same image, own
database, own subdomain - `vakproef1.markmeijerman.nl` and `vakproef2.markmeijerman.nl`.
Everything merged to `main` has to reach both, without a person typing a command, and a
deploy of the second instance that fails must not take the first one with it or fail
silently.

The forces:

- The image that ships must be the image the gate judged. A deploy that builds its own
  is a deploy of bytes nothing tested, and on a runner with a different cache it is not
  even the same bytes.
- A failed deploy has to be visible on the run page *and* leave the customer served. A
  half-applied deploy is worse than no deploy: nothing says which code is live.
- The same procedure must work when a person is at a shell at 02:00. A pipeline that
  can only be explained by reading YAML is a pipeline nobody dares to unblock.
- Two customers on one host still may not be able to reach each other. That is a
  network question and a database question, not a workflow one.

Considered and rejected:

- **`needs: deploy` inside `ci.yml`.** It ties the deploy to the check branch protection
  requires: a deploy failure would turn the required "ci" check red *after* a green pull
  request, and every pull request run would carry two jobs that cannot be useful for it.
- **`pull_request` or `push` on the deploy workflow itself.** Either deploys a commit the
  gate has not finished judging, or deploys from a branch whose workflow file a pull
  request can edit - and the deploy holds the server's key.
- **A deploy runner (a long-lived agent on the VPS).** One more service to patch, and the
  credential it holds is the same one ssh would hold.
- **Kubernetes, Nomad, or a blue/green pair per instance.** Two processes and a database
  each for two customers on one VPS. The whole point of ADR-0004 is that per-customer
  operations are cheap; that is affordable because they are small.
- **`latest` as the deployed tag.** It names whatever was pushed last, not what passed.

## Decision

CI is the only producer. Its `image` job pushes `ghcr.io/mjmeijerman/vakproef/app:<commit
sha>` on a push to `main`. A second workflow, `.github/workflows/deploy.yml`, triggers on
`workflow_run` of `ci` for `main`, checks that the sha's manifest exists in GHCR, and then
deploys to two GitHub Environments (`vakproef1`, `vakproef2`) as a matrix with
`fail-fast: false`. Each environment carries its own host, deploy user, ssh key and
instance URL; nothing about a customer is in the repository. The container registry login
on the server uses the run's own `GITHUB_TOKEN`, scoped by `packages: read`, and not a
long-lived personal access token: one secret fewer to create, rotate and leak, and the
login is repeated on every deploy, right before the pull that needs it.

The package did not rename itself with the repository: GHCR keeps the images built under
the previous repository name in a package of that name, so a rollback to a tag built before the
rename pulls from there, and whether that package is still linked to this repository (and so
still readable by the deploy's `packages: read` token) is checked on the first deploy after the
rename instead of assumed. A tag built after it lives in `ghcr.io/mjmeijerman/vakproef/app`, and
that is the package a rollback should reach for.

One compose file, `deploy/docker-compose.prod.yml`, parameterised by an environment file
that lives only on the server: `INSTANCE` (the compose project, so containers, network and
volumes are per customer), `IMAGE_REF`, `IMAGE_TAG`, `APP_PORT`, `APP_URL`, `DB_*`. The
workflow copies the compose file, its nginx config and `scripts/deploy-instance.sh` into
`/opt/<instance>` and runs that script there with the sha - so CI and a person at a shell
run the same command, in the same order.

The script is the contract: take a lock, compare with the tag deployed last time and stop
if it is the same, pull, migrate as its own step *before* the new containers exist,
`up -d`, wait for `/up` to answer 200 with the instance's own Host header. On failure it
puts the previous tag back, records that, prints the logs, and exits non-zero - which is
the red run. A migration is not undone by that; the runbook says what to do instead.

## Consequences

Easier: a merge deploys both customers in about a minute each; the image either exists
for a sha or the run stops before touching anything; a bad code deploy is one command
away from the previous tag; each instance's failure is independent and named on the run
page; a rollback needs no repo checkout, only ssh and a sha.

Harder: N deployments means N migrations that can fail (accepted in ADR-0004); a
destructive migration still needs a restore, not a rollback; the host has to be
provisioned - host nginx with TLS per name, MariaDB reachable on the bridge, one database
and login per instance, one environment file per instance, a non-root deploy user with
docker and an ssh key. None of that is in this repository, on purpose.

Notice it is wrong when: a deploy run goes green while an instance answers a different
`APP_URL` than its own name (the health check sends the Host header for exactly this);
someone runs `docker compose up` by hand in an instance directory (which is why the script
keeps `.deployed-tag` - the only record of what is live); or CI stops publishing the sha
tag and a deploy starts rebuilding instead.
