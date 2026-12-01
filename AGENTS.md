# AGENTS.md

Rules for anyone (human or agent) changing this repository. Read this before the
first edit; the CI pipeline enforces most of it.

## What this project is

Credentia is a training and certification platform for medical professionals:
courses are published, learners enrol and make progress, exams lead to
certificates that expire and can be revoked. Three bounded contexts, one Laravel
application, one deployable container.

## Non-negotiables

1. **Everything runs in Docker.** There is no host PHP, Composer or Node for this
   project. Use `make up`, `make sh`, `make test`, `make ci`. A command that needs
   `php`, `composer` or `npm` directly on the host is wrong.
2. **`make ci` is green before you open a pull request.** The gate is Pint,
   Larastan level 8 (no baseline), all four Pest suites, `npm run build` and the
   production image build. The same target runs in CI; never add a check to one
   and not the other.
3. **The domain never imports the framework.** `src/*/Domain` uses PHP SPL only:
   no `Illuminate\*`, no `App\*`, no Eloquent, no facades, no Carbon. It uses
   `DateTimeImmutable` and the `Clock` port for time.
4. **Ports live in `Domain`, implementations in `Infrastructure`.** A repository
   interface is declared next to the aggregate it stores; the Eloquent
   implementation sits in `Infrastructure/Persistence`. Bindings are registered in
   the context's own service provider.
5. **No cross-context imports, no cross-context joins, no shared Eloquent models.**
   Contexts talk through domain events on the transactional outbox with idempotent
   consumers.
6. **No secrets in the repository.** `.env.example` carries placeholders only.
   Production values live on the server (Ansible vault); local values are
   throwaway development credentials.

## Layout

```
app/                  Framework plumbing: providers, middleware, HTTP kernel bits, Filament panels
src/<Context>/        Catalog, Enrollment, Certification (and Shared)
  Domain/             Aggregates, value objects, domain events, exceptions, ports
  Application/        Commands, queries, handlers, DTOs
  Infrastructure/     Eloquent repositories, mappers, HTTP adapters, service provider
tests/Unit/           Pure PHP, no Laravel bootstrap, no database
tests/Integration/    Repositories, mappers, outbox, migrations - real MariaDB
tests/Functional/     HTTP endpoints: status codes, validation, authorisation
tests/Arch/           Layer boundaries, enforced on every run
docs/adr/             Architecture decision records
docs/runbook.md       Deploy, rollback, backup, restore
docker/               Dockerfile, compose for development, php/nginx configuration
deploy/               Production compose and deployment material
```

`App\` stays framework plumbing. New domain code goes under `Credentia\`
(`src/`), never under `App\`.

## Tests: which suite, and why

| Suite | Put what here | Rules |
|---|---|---|
| Unit | Aggregates, value objects, policies, pure functions | No Laravel bootstrap, no DB, no clock; use the `Clock` port |
| Integration | Repositories, mappers, outbox, migrations, external HTTP | Real MariaDB (`credentia_testing`), `RefreshDatabase`, `Http::fake` for outbound calls |
| Functional | HTTP endpoints, auth, validation, redirects | One test per behaviour, assert status codes and side effects |
| Arch | Layer rules | Add a rule here before you rely on a convention |

Every pull request adds tests or explains in the PR body why it does not. Never
weaken an assertion to make a change pass: change the production code or ask.

## Working agreement

- Conventional commits (`feat(catalog): ...`, `fix(outbox): ...`), small PRs, one
  concern each, reviewable in one sitting.
- No merge commits; branches are merged with a linear history.
- Formatter and static analysis are not negotiable: run `make lint` and
  `make stan` before pushing, `make ci` before opening the PR.
- Documentation: architecture decisions as ADRs in `docs/adr/`, operational steps
  in `docs/runbook.md`. Code, identifiers, commit messages, ADRs, comments and
  this file are in English; `README.md` and user-facing documentation are in
  Dutch.
- Scope discipline: anything not needed for the current PR is a new PR, not a
  detour.

## Local development

```sh
make up       # build and start app, nginx, MariaDB, Redis, Horizon, Vite
make sh       # shell inside the application container
make migrate  # run migrations
make test     # all Pest suites
make ci       # the full quality gate
```

Ports: application on <http://localhost:8080>, MariaDB on 3307, Redis on 6380,
Vite on 5173. Health check: <http://localhost:8080/up>.
