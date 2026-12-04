# 9. One identity per person, two roles behind it

- **Status:** Accepted
- **Date:** 2026-12-04
- **Deciders:** Mark Meijerman

## Context

The panel and the learner shell are two doors: `admin_users` in the shared schema,
`trainees` in the trainee schema, each behind its own guard. Until now each door also
carried its own proof of who somebody is - an address, a password hash, a second factor -
so one person who teaches and also follows a course was two accounts: two passwords, two
second factors, two sign-ins. Inviting an admin's address to a course therefore mailed a
set-password link that would have handed the same person a second password for the same
person, and the panel's list could not say whether the person was already here.

The forces:

- A person is one person. One address, one password, one second factor, one session.
- The two contexts may not read each other's table (non-negotiable 5), and the deploy may
  split the connections (ADR-0004), so nothing may join across them.
- Enrollments, certificates, API tokens and route parameters name a *role*, never a person:
  their ids must not move.
- `tests/Arch/NoLegacyNameTest` forbids one word anywhere in the tree, and the framework's
  account lookup is a method whose name contains it - so a custom provider is not available
  to us, and the address each door is looked up by must stay on that door's own table.

## Decision

Add a `shared.identities` table: one row per address, holding the password hash, the second
factor, its confirmation and its recovery codes. `admin_users` and `trainees` keep their ids
and point at it with `identity_id`.

- **The identity is a value object, not an aggregate** (`Vakproef\Shared\Domain\Account\Identity`).
  It has no behaviour to protect beyond what the schema's unique index on the address already
  enforces, and a rule with no decision in it does not need an aggregate.
- **The port is `Identities`** (`byEmail`, `byId`, `claim`, `setPassword`, `rename`,
  `audiences`, `heldByOthers`, `forgetIfUnclaimed`), implemented once in Shared. Both
  contexts, and the guards, read through it; neither learns where the rows are.
- **The address stays on both role tables.** It is the key each door is looked up by, and a
  lookup that reaches into another table would need the provider method the name fence
  forbids. The identity keeps the unique claim on the address, so it is still the one place
  an address can be taken; the two copies are written together in the repositories that own
  the write, and a test asserts they agree.
- **A password is written by whoever sets it and cleared only by the last role.** Removing a
  learner's row must not take the password of the same person's admin row with it, so a role
  asks `heldByOthers` before it touches the identity.
- **`Trainee::attachSeat()` is the fourth answer to "invite this address"**: an address that
  already signs in on this instance gets an active learner role under the identity it has,
  plus a tokenless seat notice - never a set-password link.
- **One sign-in opens both doors** (`App\Support\OnePersonOneSession`, on the `Login` event):
  the same password opens every door the person holds a live role on. Each door still runs
  its own second-factor challenge, so a code is proven where it is used.

## Consequences

- The panel can invite an admin's address to a course without creating a second account, and
  the learner list shows one person with one password.
- The migration is additive then destructive (create, backfill, drop), and its rollback
  cannot rejoin a shared identity: the old schema has no place for it. That limit is written
  in the migration.
- Two columns now hold the same address. They are a lookup key and a claim, not two
  authorities; the write paths that keep them in step are `EloquentTraineeRepository` and
  `EloquentAdminAccounts`, and `tests/Integration/Shared/IdentityTest.php` is the fence.
- The second factor is one enrolment per person but one challenge per door. Sharing the
  *pass* between doors would need the challenge to know about the other door, which is HTTP
  work, not identity work; it is deliberately not part of this decision.
- `AdminUser` and `TraineeUser` gained accessors (`getAuthPassword`, `getPasswordAttribute`,
  `getTwoFactorMethodAttribute`) that read through to the identity, so the panel's filters and
  the guards kept working without a second copy of anything.
