# 3. Event-first write path

- **Status:** Accepted
- **Date:** 2026-12-02
- **Deciders:** Mark Meijerman

## Context

Three bounded contexts have to cooperate: Catalog publishes a course, Enrollment
enrols a learner and tracks progress, Certification issues a certificate from
completed lessons and exam results. The obvious shape — a controller calls a
service, the service calls another service — makes every feature a growing web of
direct calls, and each new reaction to "a lesson was completed" means editing the
code that completes the lesson.

The forces:

- A single action has several reactions (progress, eligibility, notification,
  audit). Adding one must not require editing the action itself.
- Contexts must stay separable (non-negotiable 5 in `AGENTS.md`): the boundary has
  to be a message, not a method call.
- Reviewers need one predictable place to look for "what happens when X happens".
- HTTP must keep its usual semantics: validation and authorisation belong to the
  request, in the controller, where the status code is decided.

## Decision

The write path is event-first:

```
HTTP request                                        one correlation id
  -> controller       FormRequest validation, policy/gate authorisation
  -> ONE intent event        LessonCompletionRequested
  -> listener (same context, in-request)  -> ONE command
  -> handler          aggregate records a fact event   LessonCompleted
  -> listeners        -> commands -> fact events -> ...      (depth <= 3)
  -> outbox           only for a step that leaves the context
```

Controllers dispatch intent events; aggregates record fact events; commands are
dispatched only from listeners. The chain — `intent event -> listener -> command ->
aggregate -> fact event -> listener -> command -> ...` — is allowed and is the normal
case, not an accident: a completion ends up in Enrollment progress and in a
Certification eligibility check without either context calling the other. The whole
chain runs synchronously inside the request unless a step is explicitly queued; only
a step that leaves the context goes through the outbox and may be async.

Three mechanisms keep a chain from becoming a tangle:

- **A depth guard.** The dispatcher carries a depth counter and one correlation id
  per request. Past `EVENT_CHAIN_MAX_DEPTH` — configured in `config/`, starting at 3,
  never a constant inside a listener — it throws instead of looping or silently
  truncating. An event that leads back to itself (A -> command -> A) hits that guard,
  and a unit test proves it does.
- **One correlation id** per incoming request, carried on every event and command in
  the chain, logged per step and inherited by the outbox consumer. "Why was this
  certificate issued?" is one log query, not an archaeology project.
- **Per-command transactions and enumerated flows.** Each command owns its
  transaction; a chain is never one transaction, so a failing step rolls back only
  itself and all-or-nothing is one command — a decision the handler names. One test
  per flow asserts the end state and the events in between, in order, so an extra
  listener breaks a test instead of quietly changing behaviour. In-request listeners
  run once; outbox consumers dedupe on event id, so a re-delivered fact event never
  issues a second certificate.

Reads bypass all of it: a controller calls a query.

## Consequences

Easier: a new reaction is a new listener, and nothing else changes. A reviewer
follows one listener to find the write. Context boundaries become visible in the
code — an event that leaves a context goes through the outbox, and everything else
stays in-process.

Harder: a controller action is not readable in one file. "Who changes this?" is
answered by searching for a listener, and nothing at the call site hints that five
listeners will run behind one request. A failure three steps in rolls back only its
own transaction, so a partial outcome is normal and the HTTP response has to be
tested for the end of the chain rather than assumed from the controller. The depth
guard, the correlation id and the per-flow test are what keep this reviewable; drop
one of the three and a chain becomes an essay in guesswork.

Rejected alternatives:

- **Controller dispatches commands directly.** Fewer moving parts, and fine until
  the second reaction appears: then either the controller grows a second call (and
  the reactions become ordered, synchronous and coupled) or the caller of the first
  command becomes the owner of every consequence. It also invites business rules into
  controllers, which is where they are hardest to test.
- **One hop only** (controller -> event -> one listener -> command, and a listener
  may never dispatch a command again). It makes every write trivially traceable, and
  it was dropped because cross-context cooperation is the point of this design: the
  second hop is what lets Certification react to Enrollment without either context
  knowing the other exists. The depth guard buys the same traceability without
  forbidding the chain.
- **Fully asynchronous command bus.** Every command through a queue: simpler
  mental model of "everything is a message", but every write becomes eventually
  consistent, a user who saves a form cannot see the result, and the local dev loop
  and the test suite get a queue dependency for behaviour that is synchronous by
  nature. Outbox stays the exception, not the rule.

We would notice this decision is wrong if chains routinely reach the depth guard (the
flows are too tangled), if someone raises the limit to make a feature pass (that is
the guard earning its keep), or if a write path needs a transaction that spans several
listeners — that last one means the aggregate boundary is in the wrong place.

## Enforcement

Architecture tests land in PR 2: no command dispatch from `app/Http`, from console
commands, from jobs or seeders; controllers dispatch at most one event; listeners
are `final`; no listener imports another context; a context's dispatcher carries the
depth counter and the correlation id, which is why the dispatcher itself is PR 2 and
not part of this documentation change.
