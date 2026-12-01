# 1. Record architecture decisions

- **Status:** Accepted
- **Date:** 2026-12-01
- **Deciders:** Mark Meijerman

## Context

Every non-obvious choice in this repository has to be explainable months later,
and reviewable by whoever joins next. Chat history and commit messages are not
enough: they answer "what", not "why", and they disappear when a branch is
deleted.

## Decision

We record architecture decisions as ADRs in `docs/adr/`, one file per decision,
numbered `NNNN-kebab-case-title.md` and never renumbered or deleted. A decision
that is later reversed gets a new ADR that supersedes the old one; the old file
stays, with its status updated to `Superseded by ADR-000N`.

Template:

```markdown
# NNNN. Title in the imperative

- **Status:** Proposed | Accepted | Superseded by ADR-000N | Deprecated
- **Date:** YYYY-MM-DD
- **Deciders:** names

## Context

What forces are at play? What constraint makes this a decision instead of an
obvious step? Include the options that were considered and why they lost.

## Decision

What we do, in one or two sentences, in the present tense.

## Consequences

What becomes easier, what becomes harder, what we accept as a known cost, and
how we would notice that this decision was wrong.
```

Rules:

- One decision per ADR; if it needs "and also", it is two ADRs.
- Write it when the decision is made, not after the code is finished.
- ADRs are in English, like the code.

## Consequences

Reviewers can point at a file instead of a memory. The cost is a few paragraphs
per decision and the discipline to write them at the moment of choosing.
