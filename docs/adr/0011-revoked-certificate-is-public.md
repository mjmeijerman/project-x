# 11. A revoked certificate's public page says whose it was, and why it went

- **Status:** Accepted
- **Date:** 2026-12-05
- **Deciders:** Mark Meijerman

## Context

`PW-10` (Info, from the pentest in `docs/security/README.md`): the page at
`/certificaten/{number}` publishes the holder's name and, for a revoked certificate, the
reason it was withdrawn. The finding is recorded as Info and, in the same breath, as "do not
fix this by accident": everything about it looks like a disclosure bug and it is not one.

The page exists for the person who is not the holder. A ward manager, a registration clerk,
an examiner, a patient who wants to know whether the person in front of them is certified:
they have a certificate number from a letter, a CV or a badge, and no account here. What
they need is one of three answers - valid, expired, revoked - plus enough identity to be
sure the number they typed is the one they meant. A page that says "revoked" without a name
answers nothing: it cannot be told apart from a mistyped number, and a holder whose
certificate is fine has no way to prove it.

Revoking a certificate is a decision about a named medical professional's competence, taken
by an organisation that is accountable for it. The reason ("expired without renewal", "no
longer employed", "withdrawn by the examination board") is what the professional needs in
order to act, and what the organisation needs in order not to be asked the same question by
telephone. Hiding it would push the same sentence into a phone call, where it is said to
whoever asks.

The number is the access control: it is unguessable, it is checked against an alphabet with
no lookalikes, it is throttled at 30 requests a minute per address, and it carries
`X-Robots-Tag: noindex, nofollow`. What the page cannot do is confirm an address or a date
of birth, and it does not try: the personal data on it is what a certificate itself shows.

## Decision

The public certificate page publishes the holder's name, the certificate's status and, when
revoked, the reason. That is intended, and it is not to be "fixed" by removing the name or
the reason.

What would change it, and each is a change of this ADR rather than of a view:

- A certificate number stops being unguessable (a sequential id, a number on a public list),
  because then the page becomes an enumeration of every professional here.
- The reason text starts carrying health data: a medical reason ("on long-term sick leave")
  belongs nowhere public. The reason is a fixed list chosen by the administrator, and a free
  text field there would be the change that forces a different answer.
- A regulator or a customer contract asks for confirmation only, for a reason that holds up
  when written down.

Measured by: the existing functional test on `/certificaten/{number}` (unknown reference
answers 404, a revoked one answers 200 with its status and its reason, the throttle answers
429 on the 31st request in a minute), plus `docs/security/scripts/certificates.py`, which a
reviewer runs to see the page as a stranger sees it.

## Consequences

Easier: a stranger can verify a certificate in the browser without an account, and the
holder can point at the page instead of writing a letter. The organisation answers "why was
this revoked" once, in writing, in a place it controls.

Harder: a name and a revocation reason are public for as long as the page exists, which is
longer than the certificate. A holder who wants that gone has to ask the organisation to
delete the certificate, and that is an operational answer, not a code change.
