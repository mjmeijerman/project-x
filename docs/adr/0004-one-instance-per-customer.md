# 4. One instance per customer

- **Status:** Accepted
- **Date:** 2026-12-02
- **Deciders:** Mark Meijerman

## Context

Vakproef is sold to organisations that train and certify their own medical staff:
a hospital, a regional ambulance service, a professional association. Each has its
own people, its own course catalogue and its own branding, and each asks the
question a buyer always asks: who else can see our data?

Two shapes are possible. One installation serving every customer, with a tenant
column on every table and a package that remembers to add the right `where` clause.
Or one installation per customer, identical code, separate databases.

The forces:

- Data separation has to be provable, not a property of every query someone writes.
- The number of customers is small (units, not thousands) and each brings real
  money; per-customer operations are affordable, a data leak is not.
- The code has to stay simple enough for one person to hold in their head and for a
  reviewer to follow: tenancy is a cross-cutting concern that touches everything.
- Customers want their own look and their own wording; they do not want their own
  codebase.

## Decision

The same codebase and the same image serve every customer, deployed once per
customer: its own database, subdomain, admin account and backups. No tenancy package,
no tenant column, no `if (TENANT === ...)` outside configuration. Per-customer
differences come from configuration, theme data and translation files only.

The instance's name is part of that difference and part of that data: `TENANT` is any
slug the deployment chooses, and nothing in the code enumerates customers. It used to be
a closed list of three names, and the first real deploy of a fourth stopped at the
application's own boot saying the name it had been given was not one of the three - a
list that has to be edited before a customer can exist is the tenancy layer this
rejects, wearing a smaller coat. A name that is missing or not slug-shaped still stops
the boot, because that is a deployment nobody configured rather than a customer nobody
knew.

## Consequences

Easier: a customer's data is separated by the database, so a forgotten `where`
clause is a bug in one query instead of a breach. The code has no tenancy layer to
reason about, and a bug reproduces on any instance. Onboarding a customer is a
deployment with a filled-in environment, not a feature.

Harder: there are N deployments to operate — N upgrades, N backups, N certificate
renewals, N places where a migration can fail. A schema change rolls out gradually
instead of once, and every instance drifts a little unless the environment is
generated from one template. Storage and compute are per customer, so the price of a
small customer is a whole instance.

Rejected alternatives:

- **Shared database with a tenant column.** One deployment, one migration, cheap per
  customer. It fails on the one thing that matters: every query becomes a security
  decision, and a single missing scope leaks another customer's data silently. It
  also forces a tenancy package into every model, repository and test, which is the
  complexity this project cannot afford.
- **A tenancy package on top of that** (single database, schema per tenant, or
  `stancl/tenancy`-style switching). Better isolation than a column, still one
  process per tenant switching state, and the failure mode remains "some code ran
  without the tenant set". It also makes the queue, the cache and the test suite
  tenant-aware, which is exactly the coupling we are avoiding.

We would notice this decision is wrong if operating instances becomes the bottleneck:
if upgrades and backups take more time than building features, or if a customer
asks for data shared *across* customers — that is the point where a shared
installation earns its cost.

## Consequence for PR 7 (deploy)

The deploy material serves one instance: the same image, an environment file per
customer, one vhost, one database and one backup slot each. Nothing in the deploy
pipeline may assume "the" customer; a second instance is a second environment block,
not a second branch.
