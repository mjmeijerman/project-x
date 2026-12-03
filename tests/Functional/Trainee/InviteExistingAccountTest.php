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
 * The three answers to "invite this address", and the two mails they produce.
 *
 * A new address gets a set-password link; an address whose account already works gets
 * a notice with no link at all; an address that already holds a seat in this course
 * gets a sentence in the panel and no mail. The tests below are the only thing that
 * keeps the second case from quietly becoming an invitation again.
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
function inviteByPanel(string $email, Id $courseId, Id $enrollmentId, int $seed = 1, string $name = 'Anna de Vries'): void
{
    app(EventDispatcher::class)->dispatch(new TraineeInvitationRequested(
        uuid($seed + 1000),
        at('2026-01-01 09:00:00'),
        uuid($seed + 2000),
        $name,
        $email,
        $courseId,
        $enrollmentId,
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
