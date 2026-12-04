# 8. A second factor for every account, chosen by the account holder

- **Status:** Accepted
- **Date:** 2026-12-04
- **Deciders:** Mark Meijerman

## Context

An account here is a door to a medical training record: an administrator can invite,
publish and revoke; a trainee holds certificates that expire and can be withdrawn. A
password alone is one secret in one mailbox, and a mailbox is exactly what a phishing
page asks for. The two audiences differ in the tooling they have — an administrator
sits behind a desk, a trainee arrives once with a phone — so "the strongest factor for
everybody" is not a choice the instance can make for them.

The forces:

- **The choice is personal.** An authenticator app is a phone; a mailbox is not the
  same door as the password but it is close. Neither is right for everybody, and an
  administrator picking "app only" for a trainee whose phone is not a smartphone is a
  support ticket, not a policy.
- **Two doors, one implementation.** The panel signs in on the `admin` guard, the
  learner shell on the `trainee` guard; the messages, the codes and the recovery codes
  are the same story. Two copies drift, and the one that drifts is the one without a
  test.
- **The domain owns no framework.** Whatever holds "somebody is halfway through
  signing in" is storage, and `src/*/Domain` may not name a cache, a session or Redis
  (ADR-0003's layering, enforced by `tests/Arch`).
- **State between two requests.** A sign-in that starts in one request and finishes in
  the next cannot keep its half-finished state in a request-local store; the browser
  journey proved that the hard way (see "Consequences").
- **A six-digit code is worth guessing.** Any code that can be typed can be attacked
  by typing, and a factor with no attempt budget is a slower password.

## Decision

Every account — administrator and trainee — carries **one** second factor, chosen by
the account holder at enrolment: an authenticator app (TOTP, RFC 6238) or a code by
mail. There is no third option and no per-instance switch.

- **Storage on the account row.** `two_factor_method`, `two_factor_secret` (the
  provisioning secret, base32) and `two_factor_confirmed_at`, nullable, on both
  `admin_users` and `trainees`. Recovery codes are per-account rows in
  `two_factor_recovery_codes`, stored as SHA-256 hashes: ten codes, single use, shown
  once.
- **Between-request state behind ports.** `PendingTwoFactor`, `PendingEnrolment`,
  `EmailCodes` and `TotpStepGuard` are domain ports; the cache is the adapter
  (`CachePendingTwoFactor` and friends). `config('two_factor.cache_store')` names the
  store, and null means "the application's own cache" — one Redis in production.
- **The TOTP step is single-use.** A code that matches is claimed by its step counter
  for a window slightly wider than the drift it accepts, so a replayed code inside
  its own minute is refused even though it still verifies. The window is what makes
  the replay check possible at all.
- **Mail codes have a budget.** Ten minutes of life, five attempts, three sends per
  fifteen minutes — and a code only goes out when none is standing, so redrawing the
  page is not a way to spend the budget faster.
- **The gate is one middleware per audience.** `two-factor:admin` / `two-factor:trainee`
  let a pass through only for the account and audience that earned it, which is what
  keeps a shared cookie jar from carrying one person's pass to another's door. The
  pass lives in the session; the pending state does not.
- **Enrolment is part of the first sign-in.** A new account picks its factor before it
  sees a page, and only then is a session opened: "no factor, no session" holds through
  the enrolment too.
- **The write path is the project's write path** (ADR-0003): the controller dispatches
  one intent event (`TraineeTwoFactorEnrolmentRequested`, `AdminTwoFactorClearRequested`,
  …), a listener dispatches one command, the handler records a fact event, and the
  outbox carries what another context needs. The secret is on the intent, never in a
  payload an operator can read in the outbox page; the fact carries the method and the
  confirmation time.
- **Nobody removes their own door here.** Clearing a factor is an administrative act on
  somebody else's account; an administrator clearing their own is refused with a
  sentence (`CannotClearOwnTwoFactor`), because the recovery codes are the way back.

## Consequences

- A learner's first visit after an invitation is longer: choose a password, enrol a
  factor, keep the recovery codes. The invitation copy says so instead of promising a
  direct sign-in.
- Every functional test that signs in now passes the gate; `tests/TestCase.php` writes
  the pass with the account and audience it belongs to, so a test cannot accidentally
  prove a gate that is open for the wrong person.
- The suite needs a cache that isolates each test (`useOwnCache()`), and the browser
  journey needs one that survives a request: the test stack therefore names a
  separate store for the second factor and leaves the default one per request, which
  is also what keeps the throttle and the cropper's previews out of the harness's way.
- A mail code is slower than a TOTP code and depends on a mailer; an instance whose
  mail is broken has trainees who cannot sign in. That is the cost of letting people
  choose a mailbox, and it is why the enrolment confirms the channel with a code
  before it commits: a factor nobody can receive is caught at enrolment, not later.
- The outbox label set grew by twelve sentences per locale, and `docs/events.md` names
  the six events per door.
