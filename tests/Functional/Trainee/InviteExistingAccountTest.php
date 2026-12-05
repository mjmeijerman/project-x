<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Mail;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\TraineeInvitationRequested;
use Vakproef\Trainee\Domain\Exception\TraineeAlreadyInCourse;
use Vakproef\Trainee\Infrastructure\Mail\InvitationMail;
use Vakproef\Trainee\Infrastructure\Mail\SeatNoticeMail;

/*
 * The four answers to "invite this address", and the two mails they produce.
 *
 * A new address gets a set-password link; an address whose account already works gets
 * a notice with no link at all; an address that already holds a seat in this course
 * gets a sentence in the panel and no mail; and an address that signs in on this
 * instance on the *other* door - an admin's - gets a seat under the identity it already
 * has, never a set-password link that would hand the person a second password for the
 * same account. The tests below are the only thing that keeps the last two cases from
 * quietly becoming an invitation again.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCatalogSchema();
    emptySharedSchema();

    Mail::fake();
});

/**
 * The intent the panel dispatches, from the course row and the invite modal.
 */
function inviteByPanel(string $email, Id $courseId, Id $enrollmentId, int $seed = 1, string $name = 'Anna de Vries', string $courseTitle = 'Reanimatie bij kinderen'): void
{
    app(EventDispatcher::class)->dispatch(new TraineeInvitationRequested(
        uuid($seed + 1000),
        at('2026-01-01 09:00:00'),
        uuid($seed + 2000),
        $name,
        $email,
        $courseId,
        $enrollmentId,
        $courseTitle,
    ));
}

it('mails a set-password link to an address this instance does not know', function (): void {
    inviteByPanel('nieuw@example.com', uuid(1), uuid(2));

    Mail::assertSent(InvitationMail::class);
    Mail::assertNotSent(SeatNoticeMail::class);

    $trainee = DB::connection('trainee')->table('trainees')->where('email', 'nieuw@example.com')->first();

    expect($trainee?->status)->toBe('invited')
        ->and($trainee?->invitation_token_hash)->not->toBeNull();
});

it('mails a tokenless notice to an account that already works, and grants the seat', function (): void {
    aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');

    inviteByPanel('anna@example.com', uuid(1), uuid(2));

    // The notice is about the course that was just handed over, so its one link opens that
    // course's first lesson instead of a list the person has to find their way out of.
    Mail::assertSent(SeatNoticeMail::class, fn (SeatNoticeMail $mail): bool => $mail->url === route('learner.lessons.show', ['course' => uuid(1)->toString(), 'lesson' => 1]));
    Mail::assertNotSent(InvitationMail::class);

    // No second account, and the notice carries no set-password link.
    expect(DB::connection('trainee')->table('trainees')->count())->toBe(1);
    expect(DB::connection('trainee')->table('trainee_outbox_messages')->pluck('event_name')->all())
        ->toContain('trainee.seat_granted');
});

it('gives the address of an admin a seat under the identity it already has, and mails no invitation', function (): void {
    $admin = anAdmin('beheer@example.com');

    inviteByPanel('beheer@example.com', uuid(1), uuid(2));

    Mail::assertSent(SeatNoticeMail::class);
    Mail::assertNotSent(InvitationMail::class);

    $trainee = DB::connection('trainee')->table('trainees')->where('email', 'beheer@example.com')->first();

    expect($trainee?->status)->toBe('active')
        ->and($trainee?->invitation_token_hash)->toBeNull()
        // One person, two roles, one row that proves who they are.
        ->and($trainee?->identity_id)->toBe($admin->identity_id)
        ->and(DB::connection('shared')->table('identities')->count())->toBe(1)
        // The password the panel already had is still the password: the seat did not reset it.
        ->and(identityHash('beheer@example.com'))->toBe($admin->password)
        ->and(DB::connection('trainee')->table('trainee_outbox_messages')->pluck('event_name')->all())
        ->toContain('trainee.seat_granted');

    // And that one password opens the learner's door too.
    expect(Auth::guard('trainee')->attempt(['email' => 'beheer@example.com', 'password' => 'geheim']))->toBeTrue();
});

it('refuses in a sentence and mails nothing when the trainee already holds this seat', function (): void {
    $trainee = aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');

    $course = uuid(1);

    // The seat this account was invited for: that is what "already enrolled" means here.
    DB::connection('trainee')->table('trainees')->where('id', $trainee->getKey())->update(['course_id' => $course->toString()]);

    expect(fn () => inviteByPanel('anna@example.com', $course, uuid(3)))
        ->toThrow(TraineeAlreadyInCourse::class);

    Mail::assertNotSent(InvitationMail::class);
    Mail::assertNotSent(SeatNoticeMail::class);
});
