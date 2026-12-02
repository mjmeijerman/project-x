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
HTTP request
  -> controller       FormRequest validation, policy/gate authorisation
  -> dispatch ONE intent event        LessonCompletionRequested
  -> listener (same context, synchronous, in-request)
  -> dispatch ONE command
  -> handler          aggregate records a fact event   LessonCompleted
  -> remaining listeners, same context, each in its own transaction
  -> outbox           only for events that leave the context
```

Controllers dispatch intent events; aggregates record fact events. Commands are
dispatched only from listeners. Reads bypass all of it: a controller calls a query.

## Consequences

Easier: a new reaction is a new listener, and nothing else changes. A reviewer
follows one listener to find the write. Context boundaries become visible in the
code — an event that leaves a context goes through the outbox, and everything else
stays in-process.

Harder: every write costs one indirection, so "who changes this?" is answered by
searching for a listener instead of following a call. A listener is invisible at the
call site: nothing in the controller hints that five listeners will run, and a
failure in the third one rolls back only its own transaction. Debugging needs the
event log rather than a stack trace.

Rejected alternatives:

- **Controller dispatches commands directly.** Fewer moving parts, and fine until
  the second reaction appears: then either the controller grows a second call (and
  the reactions become ordered, synchronous and coupled) or the caller of the first
  command becomes the owner of every consequence. It also invites business rules into
  controllers, which is where they are hardest to test.
- **Fully asynchronous command bus.** Every command through a queue: simpler
  mental model of "everything is a message", but every write becomes eventually
  consistent, a user who saves a form cannot see the result, and the local dev loop
  and the test suite get a queue dependency for behaviour that is synchronous by
  nature. Outbox stays the exception, not the rule.

We would notice this decision is wrong if listeners start calling each other's
commands to get ordering, or if a write path starts needing a transaction that spans
several listeners; both mean the aggregate boundary is in the wrong place.

## Enforcement

Architecture tests land in PR 2: no command dispatch from `app/Http`, from console
commands, from jobs or seeders; controllers dispatch at most one event; listeners
are `final`; no listener imports another context.
