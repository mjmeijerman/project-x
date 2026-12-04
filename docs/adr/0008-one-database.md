# 8. One instance, one database

- **Status:** Accepted
- **Date:** 2026-12-04
- **Deciders:** Mark Meijerman

## Context

The repository started with a schema per bounded context: `vakproef_catalog`,
`vakproef_enrollment`, `vakproef_certification`, `vakproef_trainee`, and the
connections to reach them. The separation was meant to be a boundary, so that a
context could not read another's tables.

It never was one. Nothing checked that a cross-context join did not happen, and the
suite ran every context against one schema anyway: a split nobody tests is a split
nobody has. What it did cost was real: five empty schemas on every fresh clone, five
`DB_DATABASE` variables to set, migrations that ran once per connection, and a
`make fresh` that left twins behind. ADR-0004 already settles that customers are
separated by being in different databases; the per-context schemas bought no
isolation on top of that.

## Decision

One instance runs one schema. `config/database.php` declares `mysql` and the five
context connections, every one of them pointed at `DB_DATABASE` with no suffix; the
schema-per-context split stays available through the `*_DB_DATABASE` overrides, for
the day a context has to move, but it is not the default and no environment sets it.
The boundary between contexts is enforced by code - no cross-context imports,
commands never cross, communication through events and the outbox - and by
`tests/Arch`, not by the schema.

One driver, too: MariaDB is the only connection the image speaks. `config/database.php`
defaults `DB_CONNECTION` to `mysql`, `config/queue.php` takes the app's default
connection instead of a fallback of its own, and `docker/entrypoint.sh` assumes the
same when the variable is missing. A stray `'sqlite'` default was the one way a fresh
container could boot against a file and write its jobs into it without an error.

## Consequences

- A fresh clone creates two schemas: `vakproef` and `vakproef_testing`. Nothing else.
- Moving a context out later is an environment variable, not a refactor: set
  `CATALOG_DB_DATABASE` and its migrations and connection follow.
- Isolation between customers is deployment, not `where tenant_id = ?` (ADR-0004).
- A mistake that used to be caught by the database - a join across contexts - is
  caught by review and by `tests/Arch` instead. That is the trade: cheaper setup,
  weaker mechanical boundary.
- `tests/Arch/NoStrayDriverTest.php` fails, naming the file, when a second driver
  appears as a served default under `config/` or `docker/`.

## What would make us revisit

A context whose load or data volume genuinely cannot share a server with the rest:
then it moves to its own schema through the overrides already in place, and that
move gets its own ADR saying so. A second database *engine* (PostgreSQL for
reporting, say) needs a new ADR and a connection in `config/database.php`, because
the migrations would have to be tested against it first.
