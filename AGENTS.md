# AGENTS.md

Rules for anyone (human or agent) changing this repository. Read this before the
first edit; the CI pipeline enforces most of it.

## What this project is

Vakproef is a training and certification platform for medical professionals:
courses are published, learners enrol and make progress, exams lead to
certificates that expire and can be revoked. Three bounded contexts, one Laravel
application, one container.

## Non-negotiables

1. **Everything runs in Docker.** There is no host PHP, Composer or Node for this
   project. Use `make up`, `make sh`, `make test`, `make ci`. A command that needs
   `php`, `composer` or `npm` directly on the host is wrong. `make test-down` stops
   the stack and keeps its volumes; `make nuke-test` is the clean slate.
2. **`make ci-full` is green before you open a pull request.** `make ci` is what
   CI runs: Pint, Larastan level 8 (no baseline), all four Pest suites (eight
   parallel workers, one database each), `npm run build`, the production image and
   the smoke test. `make ci-full` adds the two checks CI does not run: coverage
   (pcov, serial) and the browser journey. Never add a check to one and not the
   other, and never open a pull request on `make ci` alone.
3. **The domain never imports the framework.** `src/*/Domain` uses PHP SPL only:
   no `Illuminate\*`, no `App\*`, no Eloquent, no facades, no Carbon. It uses
   `DateTimeImmutable` and the `Clock` port for time.
4. **Ports live in `Domain`, implementations in `Infrastructure`.** A repository
   interface is declared next to the aggregate it stores; the Eloquent
   implementation sits in `Infrastructure/Persistence`. Bindings are registered in
   the context's own service provider.
5. **No cross-context imports, no cross-context joins, no shared Eloquent models.**
   Contexts talk through domain events — see "The write path is event-first".
6. **No secrets in the repository.** `.env.example` carries placeholders only.
   Production values live on the server (Ansible vault); local values are
   throwaway development passwords.

## Layout

```
app/                  Framework plumbing: providers, middleware, kernel bits, Filament panels
src/<Context>/        Catalog, Enrollment, Certification, Trainee (and Shared)
  Domain/             Aggregates, value objects, domain events, exceptions, ports
  Application/        Commands, queries, handlers, DTOs
  Infrastructure/     Eloquent repositories, mappers, HTTP adapters, service provider
tests/Unit/           Pure PHP, no Laravel bootstrap, no database
tests/Integration/    Repositories, mappers, outbox, migrations - real MariaDB
tests/Functional/     HTTP endpoints: status codes, validation, authorisation
tests/Arch/           Layer boundaries, enforced on every run
tests/e2e/            Playwright browser journeys against the test stack
scripts/              pr-check.sh, coverage-gate.php, workflow-env-guard.sh
docs/adr/             Architecture decision records
docs/runbook.md       Deploy, rollback, backup, restore
docker/               Dockerfile, compose for development, php/nginx config
deploy/               Production compose and deployment material
```

`App\` stays framework plumbing; new domain code goes under `Vakproef\` (`src/`).

## Tests: which suite, and why

| Suite | Put what here | Rules |
|---|---|---|
| Unit | Aggregates, value objects, policies, pure functions | No Laravel bootstrap, no DB, no clock; use the `Clock` port |
| Integration | Repositories, mappers, outbox, migrations, external HTTP | Real MariaDB (`vakproef_testing`), `RefreshDatabase`, `Http::fake` for outbound calls |
| Functional | HTTP endpoints, auth, validation, redirects | One test per behaviour, assert status codes and side effects |
| Arch | Layer rules | Add a rule before relying on a convention |

Every pull request adds tests or says in its body why not. Never weaken an
assertion to make a change pass: change the production code or ask.

## The write path is event-first

```
HTTP request
  -> controller  FormRequest validation, policy/gate authorisation
  -> intent event     LessonCompletionRequested
  -> listener -> command -> aggregate records a fact event   LessonCompleted
  -> more listeners (own transaction each)  |  outbox for other contexts
```

- A controller validates, authorises and dispatches **exactly one** domain event,
  never a command.
- A command is dispatched **only** from an event listener: never from a controller,
  console command, queued job, Filament action or seeder.
- Controllers dispatch *intent* events (`LessonCompletionRequested`); aggregates
  record *fact* events (`LessonCompleted`).
- That chain normally runs synchronously, in-request, in one context. Only a step
  that leaves the context goes through the outbox, and only that step may be async.
- **Bounded depth.** The dispatcher counts depth per request and throws past
  `EVENT_CHAIN_MAX_DEPTH` (`config/`, starts at 3) instead of looping; a unit test
  proves a cycle hits it.
- **One correlation id per request**, on every event and command in the chain, logged per step and
  inherited by the outbox consumer: "why was this certificate issued" is one query.
- **Each command owns its transaction.** A chain is never one transaction; a
  failing step rolls back only itself. All-or-nothing is one command, named as such
  in the handler.
- **The response shows the end of the chain**: a functional test asserts the changed state is visible
  in the response. Queueing a step is explicit, never a default.
- **A chain is enumerated, not emergent**: one test per flow asserts the end state
  and the events in between, in order, so an extra listener breaks a test.
- **Idempotency**: in-request listeners run once; outbox consumers dedupe on event id, so a
  re-delivered fact event never issues a second certificate.
- One event may fan out to several commands. Listeners are independent,
  idempotent, each owns its transaction; their order is not a contract.
- Validation and authorisation stay outside the event path; a listener never
  decides a 403.
- Reads are queries, straight from the controller; no events on that path.
- Commands never cross a bounded context. Events may.

Cost: one indirection per write; see
[ADR-0003](docs/adr/0003-event-first-write-path.md).

## One instance per customer

Every customer runs the same codebase and image, deployed once per customer: own
database, own subdomain, own admin account, own backups. Not multi-tenant.

- No tenancy package, no `tenant_id` column, no `if (TENANT === ...)` outside
  configuration.
- Per-customer differences come from configuration, theme data and translation
  files, never from branching code.
- Customers cannot see each other's data because they are not in the same database:
  that separation is the security boundary, not a `where tenant_id = ?`.

See [ADR-0004](docs/adr/0004-one-instance-per-customer.md).

### Per-instance customisation

**Theming.** An instance stores a bounded set of design tokens (brand, logo,
colours, typography, radius), rendered as CSS custom properties into the Blade
shell; Sass holds the defaults. No free-form CSS, HTML or JS from the admin: a token
set is auditable, a style editor is an XSS hole.

**Translations.** `lang/nl` and `lang/en` decide which keys exist. An admin may
override the *value* of an existing key, never create one; a missing key is a bug,
and a test keeps the locales in sync.

## Working agreement

- Conventional commits (`feat(catalog): ...`, `fix(outbox): ...`), small PRs, one
  concern each, reviewable in one sitting.
- No merge commits; branches are merged with a linear history.
- Documentation: decisions as ADRs in `docs/adr/`, operations in `docs/runbook.md`.
  Code, identifiers, commit messages, ADRs, comments and this file are English;
  `README.md` and user-facing docs are Dutch.
- Scope discipline: what the current PR does not need is a new PR, not a detour.
- `make pr-check BODY=<file>` checks a pull request body before it goes out: a
  `Mission:` line, a `Review tier:`, a word about the tests, and a tier raised to
  High when the diff touches the gate, the image, the deploy material or this file.

## Local development

`make help` lists every target. Application on <http://localhost:8080>, MariaDB on 3307,
Redis on 6380, Vite on 5173, health on <http://localhost:8080/up>.

There is no `bin/` here: `bin/pr-ready`, `bin/preflight` and `delegate` live in `~/.pi/bin`.
This repo's gates are `make ci-full` (before a pull request) and `make ci` (on every save).
