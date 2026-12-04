# Domain events

Two shapes, two purposes (ADR-0003):

- an **intent** event is what someone asked for (`…Requested`). A controller dispatches
  it; a listener in the same context turns it into exactly one command. It never
  leaves its context and is never written to an outbox.
- a **fact** event is what happened (`…Completed`, `…Published`). The aggregate records
  it, the command handler writes it to its context's outbox in the same transaction,
  and the relay publishes it. A fact event that another context needs is the only kind
  that crosses a boundary, and it always arrives from that outbox.

`tests/Arch/ArchitectureTest.php` reads this file: every event class in
`src/*/Domain/Event` must have a row here, so an event nobody documented fails the
build before a consumer silently misses it.

## Fact events (cross the boundary through the outbox)

| Event | Producer | Consumers | Payload fields | Version |
|---|---|---|---|---|
| `catalog.course_drafted` | Catalog | Certification — `Infrastructure/Projection/CourseTitleProjector`: the only fact that carries a title, and the title a certificate prints | `course_id`, `code`, `title`, `version`, `status`, `occurred_at` | 1 |
| `catalog.lesson_added` | Catalog | Enrollment — `Infrastructure/Projection/CourseCurriculumProjector` | `course_id`, `lesson_id`, `version`, `status`, `lessons[]`, `prerequisites[]`, `occurred_at` | 1 |
| `catalog.course_published` | Catalog | Enrollment — `Infrastructure/Projection/CourseCurriculumProjector` | `course_id`, `version`, `status`, `lessons[]`, `prerequisites[]`, `occurred_at` | 1 |
| `catalog.course_archived` | Catalog | Enrollment — `Infrastructure/Projection/CourseCurriculumProjector` | `course_id`, `version`, `status`, `lessons[]`, `prerequisites[]`, `occurred_at` | 1 |
| `catalog.content_translated` | Catalog | Enrollment — `Infrastructure/Projection/ContentProjector`: one row per field and locale, so a lesson body or a course summary arrives without a second call | `course_id`, `entity_type`, `entity_id`, `field`, `translations{locale: value}`, `occurred_at` | 1 |
| `catalog.lesson_detailed` | Catalog | Enrollment — `Infrastructure/Projection/ContentProjector` | `course_id`, `lesson_id`, `minutes`, `occurred_at` | 1 |
| `catalog.question_set_changed` | Catalog | Enrollment — `Infrastructure/Projection/ContentProjector`: the whole set, answer key included, so grading never calls back into Catalog | `set_id`, `course_id`, `owner_type`, `owner_id`, `pass_mark`, `questions[]` (`question_id`, `position`, `prompt{}`, `explanation{}`, `correct_option_id`, `options[]`), `version`, `occurred_at` | 1 |
| `enrollment.learner_enrolled` | Enrollment | none yet — deliberately unconsumed until Certification (PR 6) needs it | `enrollment_id`, `learner_id`, `course_id`, `lesson_count`, `occurred_at` | 1 |
| `enrollment.lesson_completed` | Enrollment | none yet — Certification (PR 6) reacts to this one | `enrollment_id`, `lesson_id`, `occurred_at` | 1 |
| `enrollment.enrollment_completed` | Enrollment | Certification — `Application/Listener/IssueCertificateOnEnrollmentCompleted` issues exactly one certificate from this one | `enrollment_id`, `learner_id`, `learner_name`, `course_id`, `occurred_at` | 1 |
| `enrollment.withdrawn` | Enrollment | none yet — a freed seat is on the panel's outbox page and is there for whoever needs it | `enrollment_id`, `learner_id`, `course_id`, `occurred_at` | 1 |
| `enrollment.lesson_checklist_item_toggled` | Enrollment | none yet — a learner's own tick, and it is deliberately not progress: no count, no exam, no certificate reads it | `enrollment_id`, `lesson_id`, `item_key`, `checked`, `occurred_at` | 1 |
| `enrollment.quiz_attempted` | Enrollment | Certification — the existing `IssueCertificateOnEnrollmentCompleted` listener is reached through `enrollment.enrollment_completed`, which a passing exam attempt records; this fact is the audit trail of the attempt itself | `enrollment_id`, `owner_type`, `owner_id`, `score_basis_points`, `passed`, `occurred_at` | 1 |
| `certification.certificate_issued` | Certification | none yet — the certificate is published by its number on `/certificates/{number}`, so no other context needs it | `certificate_id`, `number`, `learner_id`, `course_id`, `occurred_at` | 1 |
| `certification.certificate_revoked` | Certification | none yet — a consumer that caches "valid" has to act on this one | `certificate_id`, `number`, `reason`, `occurred_at` | 1 |
| `trainee.trainee_invited` | Trainee | Enrollment — `Infrastructure/.../EnrollLearnerOnTraineeInvited` reserves the seat: the enrollment id was chosen before the mail went out, so a re-delivery finds the enrollment it already made | `trainee_id`, `name`, `email`, `expires_at`, `course_id`, `enrollment_id`, `occurred_at` | 1 |
| `trainee.invitation_accepted` | Trainee | none yet — the account is active and the login guard reads the row directly | `trainee_id`, `email`, `occurred_at` | 1 |
| `trainee.invitation_reissued` | Trainee | none yet — a new token replaced the old one, and the old link stopped working | `trainee_id`, `email`, `expires_at`, `occurred_at` | 1 |
| `appearance.changed` | Shared (the appearance aggregate) | none yet — the tokens are read back by `Application/Appearance/CurrentAppearance` on the next render, and a consumer that caches rendered CSS would be the one to act on this | `instance`, `tokens{brand, logo, primary, secondary, accent, success, warning, danger, font_stack, radius, density, mode}`, `occurred_at` | 1 |

`lessons[]` is `{lesson_id, title, position}`, ordered by position. `prerequisites[]` is
`{lesson_id, required_lesson_ids[]}`. Every curriculum-carrying event carries the
**whole** curriculum at its `version`, so a consumer never calls back into Catalog.

`version` is the course's row version. A consumer compares it with what it stored and
ignores an older event: the outbox is at-least-once, and a re-ordered delivery must
not roll a curriculum back. A re-delivered event id applies once (dedupe on
`processed_events`).

## Intent events (in-request only, never in an outbox)

| Event | Producer | Consumers | Payload fields | Version |
|---|---|---|---|---|
| `catalog.course_creation_requested` | Catalog HTTP | `Application/Listener/CreateCourseOnCourseCreationRequested` | `course_id`, `code`, `title`, `occurred_at` | 1 |
| `catalog.lesson_addition_requested` | Catalog HTTP | `Application/Listener/AddLessonOnLessonAdditionRequested` | `course_id`, `lesson_id`, `title`, `occurred_at` | 1 |
| `catalog.course_publication_requested` | Catalog HTTP | `Application/Listener/PublishCourseOnCoursePublicationRequested` | `course_id`, `occurred_at` | 1 |
| `catalog.course_archival_requested` | Catalog HTTP | `Application/Listener/ArchiveCourseOnCourseArchivalRequested` | `course_id`, `occurred_at` | 1 |
| `catalog.content_translation_requested` | Catalog HTTP and the content seeder | `Application/Listener/SetContentTranslationOnContentTranslationRequested` | `course_id`, `entity_type`, `entity_id`, `field`, `locale`, `value`, `occurred_at` | 1 |
| `catalog.lesson_detail_requested` | The panel and the content seeder | `Application/Listener/SetLessonDetailOnLessonDetailRequested` | `course_id`, `lesson_id`, `minutes`, `occurred_at` | 1 |
| `catalog.question_authored_requested` | The panel's question editor | `Application/Listener/AuthorQuestionOnQuestionAuthoredRequested` | `course_id`, `owner_type`, `owner_id`, `question_id`, `prompt{}`, `explanation{}`, `options[]` (`option_id`, `label{}`, `correct`), `occurred_at` | 1 |
| `catalog.question_removal_requested` | The panel's question editor | `Application/Listener/RemoveQuestionOnQuestionRemovalRequested` | `course_id`, `owner_type`, `owner_id`, `question_id`, `occurred_at` | 1 |
| `catalog.questions_reordered_requested` | The panel's question editor | `Application/Listener/ReorderQuestionsOnQuestionsReorderedRequested` | `course_id`, `owner_type`, `owner_id`, `question_ids[]`, `occurred_at` | 1 |
| `catalog.exam_configured_requested` | The panel's exam settings | `Application/Listener/ConfigureExamOnExamConfiguredRequested` | `course_id`, `pass_mark`, `occurred_at` | 1 |
| `enrollment.enrollment_requested` | Enrollment HTTP | `Application/Listener/EnrollLearnerOnEnrollmentRequested` | `enrollment_id`, `learner_id`, `learner_name`, `course_id`, `occurred_at` | 1 |
| `enrollment.lesson_completion_requested` | Enrollment HTTP | `Application/Listener/CompleteLessonOnLessonCompletionRequested` | `enrollment_id`, `lesson_id`, `occurred_at` | 1 |
| `enrollment.quiz_attempt_requested` | Enrollment HTTP: the lesson quiz form and the final exam form | `Application/Listener/RecordQuizAttemptOnQuizAttemptRequested` | `enrollment_id`, `owner_type`, `owner_id`, `answers{question_id: option_id}`, `occurred_at` | 1 |
| `enrollment.lesson_checklist_item_toggle_requested` | Enrollment HTTP: the checklist on a lesson page, one form per item | `Application/Listener/ToggleChecklistItemOnLessonChecklistItemToggleRequested` | `enrollment_id`, `lesson_id`, `item_key`, `checked`, `occurred_at` | 1 |
| `certification.certificate_revocation_requested` | Certification HTTP and admin panel | `Application/Listener/RevokeCertificateOnCertificateRevocationRequested` | `certificate_id`, `reason`, `occurred_at` | 1 |
| `enrollment.enrollment_cancellation_requested` | Enrollment HTTP and admin panel | `Application/Listener/CancelEnrollmentOnEnrollmentCancellationRequested` | `enrollment_id`, `occurred_at` | 1 |
| `enrollment.withdrawal_requested` | The learner shell: "Verwijderen" on a course | `Application/Listener/WithdrawEnrollmentOnEnrollmentWithdrawalRequested` | `enrollment_id`, `occurred_at` | 1 |
| `trainee.trainee_invitation_requested` | The panel: an invite action on a course, and on the trainee list | `Application/Listener/InviteTraineeOnTraineeInvitationRequested` | `trainee_id`, `name`, `email`, `course_id`, `enrollment_id`, `occurred_at` | 1 |
| `trainee.invitation_acceptance_requested` | The page an invitation link opens | `Application/Listener/AcceptInvitationOnInvitationAcceptanceRequested` | `token_hash`, `occurred_at` | 1 |
| `trainee.invitation_resend_requested` | The panel ("opnieuw uitnodigen") and the expired-link page | `Application/Listener/ResendInvitationOnInvitationResendRequested` | `email`, `occurred_at` | 1 |
| `appearance.change_requested` | The panel's Appearance page | `Application/Listener/ApplyAppearanceOnAppearanceChangeRequested` | `instance`, `tokens{...}`, `occurred_at` | 1 |
| `feature.toggle_requested` | The panel's Features page | `Application/Listener/ToggleFeatureOnFeatureToggleRequested` | `feature`, `enabled`, `occurred_at` | 1 |

Two of these intents carry something a log must not keep. A password never travels in an
event payload - `invitation_acceptance_requested` carries the token's **hash**, and the
password reaches the aggregate through the command and the hasher and stops there. The
plaintext token exists in two places only: the mail, and the request that opens it; the
row keeps the sha256.

`enrollment.enrollment_cancellation_requested` records no fact event. Nothing consumes
"this learner no longer has access": the shell reads the enrollment's status, and the
next request answers 404 by itself. A fact nobody's behaviour depends on is a row with
no reader.

`enrollment.withdrawal_requested` is the learner's version of that request and does
record one: `enrollment.withdrawn`. The difference is not symmetry for its own sake -
a cancellation is an admin taking access away, a withdrawal is a learner giving a seat
back, and the two are read back differently ("who stopped this training, and when").
Both land on `EnrollmentStatus` - `cancelled` and `withdrawn` - and both make the next
request a 404, because access is read from the same column either way.

`feature.toggle_requested` records one fact as well, `feature.toggled`, and this one is
the exception that proves the rule above: nothing consumes it, but "when did translations
go off, and who turned them back on" is a question an operator asks about an instance, and
the outbox is where the answer already lives. The row in `features` says what is true now;
the fact says since when.

## Consumers, in the other direction

A fact event may only be consumed by a listener in the consuming context that listens
for the **rehydrated** message (the relay's `RehydratedEvent`), never for the
producer's event class. That is what makes the outbox the only door between contexts,
and it is what the projections in Enrollment and Certification do.

`learner_name` and `course_id` travel in `enrollment.enrollment_completed` because the
consumer may not call back into Enrollment to ask who the learner is, and may not call
into Catalog to ask what the course is called: a certificate prints a snapshot of what
was true the day it was issued, not a live join.

## Running the relays

Each context publishes from its own outbox with its own command, because each owns its
connection:

```
php artisan catalog:outbox:relay
php artisan outbox:relay              # enrollment
php artisan certification:outbox:relay
php artisan vakproef:outbox:relay    # the shared layer (appearance)
php artisan trainee:outbox:relay     # the trainee context
```

The relays run from the scheduler, every minute (`routes/console.php`), in a
`scheduler` service (`php artisan schedule:work`) that both compose files run. Before
that service existed the schedule was correct and nothing executed it, which is how a
development stack ended up with 289 catalog facts and 2 trainee facts pending while the
screen said "je hebt nog geen cursus".

The relay is also run inside two requests, for the hop the person on the other side of
the screen is looking at: the panel's invite action relays Trainee before it confirms
(the reservation becomes an enrollment), and the exam page relays Enrollment and
Certification before it redirects (a pass shows its certificate). Those are the last
hop of a chain, not a new synchronous step in it: the relay is a separate command with
its own transaction, run after the originating command committed.

The order matters for one flow only: the enrollment relay dispatches
`enrollment.enrollment_completed`, and the Certification listener issues the certificate
in the same run. The certification relay then publishes `certification.certificate_issued`
for whoever needs it later.

### A message that cannot be published

A row is `pending`, `dispatched` or `failed`. A listener that refuses - a
`DomainRuleViolation`, such as enrolling in a course that was never published - is
recorded as `failed` after one attempt, with the reason and the code in `last_error` and
the moment in `failed_at`; waiting does not publish a course, so trying again is not a
retry, it is a loop. Any other failure (the database went away, a payload cannot be
read) stays `pending` and is tried again, up to `OUTBOX_MAX_ATTEMPTS` and then `failed`.

A failure never ends the pass: the relay publishes the rows behind it and reports how
many failed, so one bad message cannot hide a backlog again. A `failed` row is out of the
queue until a person re-opens it from `/admin/outbox`, which sets it back to `pending`
and keeps its attempts, its reason and its code - the operator sees what it cost, and
nothing wakes it up on its own.

## Accounts, invitations and password links

An account is not a bounded context: a trainee belongs to the Trainee context, an admin
is a row on the shared connection, and both sign in through their own guard
(`config/auth.php`). The two rows below are the only events those paths add, and the
reason they exist at all is that "when was this account invited" and "when was this
password last set" are questions an operator asks after a support call.

### Facts (recorded in the transaction that owns the row)

| Event | Producer | Consumers | Payload fields | Version |
|---|---|---|---|---|
| `trainee.seat_granted` | Trainee | Enrollment — `Application/Listener/EnrollLearnerOnTraineeInvited`: a second course for an account that already exists, with no new invitation | `trainee_id`, `name`, `course_id`, `enrollment_id`, `occurred_at` | 1 |
| `admin.admin_invited` | Shared (panel) | none yet — it is the audit trail of who invited whom | `admin_id`, `name`, `email`, `expires_at`, `occurred_at` | 1 |
| `admin.admin_password_set` | Shared (panel and the reset page) | none — the fact that a link was answered | `admin_id`, `occurred_at` | 1 |
| `trainee.password_reset` | Trainee | none — the fact that a learner chose a new password | `trainee_id`, `occurred_at` | 1 |

### Intents (in-request only)

| Event | Producer | Consumers | Payload fields | Version |
|---|---|---|---|---|
| `admin.admin_invitation_requested` | The panel's "Nieuwe beheerder" action | `Shared/Application/Listener/InviteAdminOnAdminInvitationRequested` | `admin_id`, `name`, `email`, `occurred_at` | 1 |
| `admin.admin_password_set_requested` | The set-password page and the reset page | `Shared/Application/Listener/SetAdminPasswordOnAdminPasswordSetRequested` | `admin_id`, `occurred_at` | 1 |
| `trainee.password_reset_requested` | The reset page | `Trainee/Application/Listener/ResetTraineePasswordOnTraineePasswordResetRequested` | `trainee_id`, `occurred_at` | 1 |

The two `password_set` intents carry the **hash** and never the password: the plaintext
exists in the form post and in the hasher, and in nothing that is written down. The
token is not in any event either — the page that follows the link verifies it, consumes
it, and dispatches the intent for the account it names, so a replayed outbox row cannot
change a password twice.

## The second factor

A second factor is per account and per instance: an admin's own code stands between a
stolen password and the panel, and a trainee's stands between one and their certificates.
Both audiences answer the same three intents and record the same three facts, so the
rows below are one shape written twice - `admin.*` for the panel, `trainee.*` for the
shell.

The secret and the recovery codes never travel in an event. The intent carries what the
command writes: for `app` that is the provisioning secret, which the row then holds
encrypted; for `email` it is null, because there is no long-lived secret to keep. The
recovery codes travel as the **sha256 hashes**, ten of them, and the plaintext exists
in one response and nowhere else - not in a log, not in the outbox, not in a mail. A
code spent at sign-in is spent in the transaction that reads it, so a re-delivered fact
event cannot spend it twice.

| Event | Producer | Consumers | Payload fields | Version |
|---|---|---|---|---|
| `admin.two_factor_enrolment_requested` | The enrolment pages (first sign-in), the seeder and `vakproef:dev-admin` | `Shared/Application/Listener/EnrolAdminTwoFactorOnAdminTwoFactorEnrolmentRequested` | `admin_id`, `method` (`app` or `email`), `secret` (nullable), `confirmed_at`, `recovery_code_hashes[]`, `occurred_at` | 1 |
| `admin.two_factor_method_change_requested` | The enrolment pages, when the account already had a factor | `Shared/Application/Listener/ChangeAdminTwoFactorMethodOnAdminTwoFactorMethodChangeRequested` | `admin_id`, `method`, `secret`, `confirmed_at`, `recovery_code_hashes[]`, `occurred_at` | 1 |
| `admin.two_factor_clear_requested` | The panel's "Tweede factor wissen" action, and a sign-in that spent a recovery code | `Shared/Application/Listener/ClearAdminTwoFactorOnAdminTwoFactorClearRequested` | `admin_id`, `actor_id`, `reason` (`admin_cleared` or `recovery_code_used`), `occurred_at` | 1 |
| `admin.two_factor_enrolled` | `Shared/Application/Command/EnrolAdminTwoFactorHandler` | none yet - the gate reads the row | `admin_id`, `method`, `confirmed_at`, `occurred_at` | 1 |
| `admin.two_factor_method_changed` | `Shared/Application/Command/ChangeAdminTwoFactorMethodHandler` | none yet | `admin_id`, `method`, `confirmed_at`, `occurred_at` | 1 |
| `admin.two_factor_cleared` | `Shared/Application/Command/ClearAdminTwoFactorHandler` | none yet | `admin_id`, `actor_id`, `reason`, `occurred_at` | 1 |
| `trainee.two_factor_enrolment_requested` | The enrolment pages (first sign-in) and the e2e seeder | `Trainee/Application/Listener/EnrolTraineeTwoFactorOnTraineeTwoFactorEnrolmentRequested` | `trainee_id`, `method`, `secret` (nullable), `confirmed_at`, `recovery_code_hashes[]`, `occurred_at` | 1 |
| `trainee.two_factor_method_change_requested` | The enrolment pages, when the account already had a factor | `Trainee/Application/Listener/ChangeTraineeTwoFactorMethodOnTraineeTwoFactorMethodChangeRequested` | `trainee_id`, `method`, `secret`, `confirmed_at`, `recovery_code_hashes[]`, `occurred_at` | 1 |
| `trainee.two_factor_clear_requested` | The panel's "Tweede factor wissen" action, and a sign-in that spent a recovery code | `Trainee/Application/Listener/ClearTraineeTwoFactorOnTraineeTwoFactorClearRequested` | `trainee_id`, `actor_id`, `reason`, `occurred_at` | 1 |
| `trainee.two_factor_enrolled` | `Trainee/Application/Command/EnrolTraineeTwoFactorHandler` | none yet | `trainee_id`, `method`, `confirmed_at`, `occurred_at` | 1 |
| `trainee.two_factor_method_changed` | `Trainee/Application/Command/ChangeTraineeTwoFactorMethodHandler` | none yet | `trainee_id`, `method`, `confirmed_at`, `occurred_at` | 1 |
| `trainee.two_factor_cleared` | `Trainee/Application/Command/ClearTraineeTwoFactorHandler` | none yet | `trainee_id`, `actor_id`, `reason`, `occurred_at` | 1 |

An admin may not clear their own factor: the last path into an instance is an admin who
can still get in, and the panel refuses that one case with `cannot_clear_own_two_factor`.
A trainee clearing their own is the ordinary case, not the exception - spending the last
recovery code clears the factor so the next sign-in is an enrolment.

## Removing an account

Two verbs, and each has one fact: revoking keeps the row and every record that names it,
deleting removes the person behind it. Both are dispatched from the panel as one intent,
turned into one command by one listener, and recorded in the shared outbox in the
transaction that wrote the row.

| Event | Producer | Consumers | Payload fields | Version |
|---|---|---|---|---|
| `admin.removal_requested` | The panel's "Toegang intrekken" and "Definitief verwijderen" actions | `Shared/Application/Listener/RemoveAdminAccountOnAdminRemovalRequested` | `admin_id`, `requested_by`, `removal` (`revoke` or `delete`), `confirmed_email`, `occurred_at` | 1 |
| `admin.access_revoked` | `Shared/Application/Command/RemoveAdminAccountHandler` | none yet — the guard reads the row, so nothing has to react | `admin_id`, `name`, `email`, `occurred_at` | 1 |
| `admin.deleted` | `Shared/Application/Command/RemoveAdminAccountHandler` | none yet | `admin_id`, `occurred_at` | 1 |
| `trainee.removal_requested` | The panel's "Toegang intrekken" and "Definitief verwijderen" actions | `Trainee/Application/Listener/RemoveTraineeAccountOnTraineeRemovalRequested` | `trainee_id`, `removal`, `confirmed_email`, `occurred_at` | 1 |
| `trainee.access_revoked` | `Trainee/Application/Command/RemoveTraineeAccountHandler` | none yet | `trainee_id`, `name`, `email`, `occurred_at` | 1 |
| `trainee.deleted` | `Trainee/Application/Command/RemoveTraineeAccountHandler` | none yet | `trainee_id`, `occurred_at` | 1 |

The deleted facts carry an id and nothing else: a name or an address in a table nobody
prunes would put back exactly what the deletion took away. The `confirmed_email` on the
intents is the typed confirmation of a delete, never a second copy of the account.

## Impersonation

An admin who looks through a learner's eyes leaves three rows, not one: the request, the
start and the end. The start is written before the redirect into the learner shell, so a
session that was borrowed is a fact in the outbox and not just a session variable.

| Event | Producer | Consumers | Payload fields | Version |
|---|---|---|---|---|
| `admin.admin_impersonation_requested` | The panel's "Inloggen als" action, and the logout of a borrowed session | `Shared/Application/Listener/RecordImpersonationOnAdminImpersonationRequested` | `admin_id`, `trainee_id`, `stopping`, `occurred_at` | 1 |
| `admin.impersonation_started` | `Shared/Application/Command/RecordImpersonationHandler` | none yet | `admin_id`, `trainee_id`, `occurred_at` | 1 |
| `admin.impersonation_stopped` | `Shared/Application/Command/RecordImpersonationHandler` | none yet | `admin_id`, `trainee_id`, `occurred_at` | 1 |

The ids are strings: a panel account has an auto-increment key and a learner has a UUID,
so the shared `Id` value object cannot carry both. Neither the session id nor the learner's
password is in any payload.
