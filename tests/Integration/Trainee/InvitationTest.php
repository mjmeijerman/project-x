<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Vakproef\Shared\Application\CorrelationContext;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\InvitationAcceptanceRequested;
use Vakproef\Trainee\Domain\Event\InvitationResendRequested;
use Vakproef\Trainee\Domain\Event\TraineeInvitationRequested;
use Vakproef\Trainee\Domain\Exception\EmailAlreadyInUse;
use Vakproef\Trainee\Domain\Exception\InvitationAlreadyUsed;
use Vakproef\Trainee\Domain\Exception\InvitationNotFound;
use Vakproef\Trainee\Domain\InvitationToken;
use Vakproef\Trainee\Infrastructure\Mail\InvitationMail;

/*
 * The invitation, from the click that asks for it to the row Enrollment reads.
 *
 * What these tests hold the code to: the plaintext token exists in the mail and
 * nowhere else, an address gets one account, a link works once, and a new link kills
 * the old one.
 */

/**
 * The token out of the link in the invitation mail. `$which` picks the mail: 'first'
 * is the invitation, 'last' is the newest after a resend.
 */
function mailedSecret(string $which = 'first'): string
{
    $mails = Mail::sent(InvitationMail::class);

    $mail = $which === 'last' ? $mails->last() : $mails->firstOrFail();

    expect($mail)->toBeInstanceOf(InvitationMail::class);

    $url = (string) $mail?->url;

    return substr($url, (int) strrpos($url, '/') + 1);
}

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCatalogSchema();
    emptySharedSchema();

    Mail::fake();
});

function invite(Id $traineeId, string $email = 'anna@example.com', ?Id $courseId = null, ?Id $enrollmentId = null, string $moment = '2026-01-01 09:00:00'): void
{
    app(EventDispatcher::class)->dispatch(new TraineeInvitationRequested(
        uuid(90),
        at($moment),
        $traineeId,
        'Anna de Vries',
        $email,
        $courseId,
        $enrollmentId,
        'Reanimatie bij kinderen',
    ));
}

it('writes a token hash and mails a link whose token is not in the row', function (): void {
    app(CorrelationContext::class)->start();

    invite(uuid(1), 'anna@example.com', uuid(2), uuid(3));

    $row = DB::connection('trainee')->table('trainees')->firstOrFail();

    expect($row)->not->toBeNull()
        ->and($row->email)->toBe('anna@example.com')
        ->and($row->status)->toBe('invited')
        ->and(identityHash('anna@example.com'))->toBeNull()
        ->and($row->invitation_token_hash)->toMatch('/^[0-9a-f]{64}$/')
        ->and($row->invitation_expires_at)->toStartWith('2026-01-03 09:00:00');

    $mailed = null;

    Mail::assertSent(InvitationMail::class, function (InvitationMail $mail) use (&$mailed): bool {
        $mailed = $mail;

        return $mail->hasTo('anna@example.com');
    });

    expect($mailed)->not->toBeNull();

    $url = (string) $mailed?->url;
    $token = substr($url, (int) strrpos($url, '/') + 1);

    expect($url)->toContain('/uitnodiging/')
        ->and($token)->toMatch('/^[0-9a-f]{64}$/')
        ->and(hash('sha256', $token))->toBe($row->invitation_token_hash)
        ->and($token)->not->toBe($row->invitation_token_hash);
});

it('writes the fact event for Enrollment, with the seat it reserved', function (): void {
    $correlation = app(CorrelationContext::class)->start();

    invite(uuid(1), 'anna@example.com', uuid(2), uuid(3));

    $message = DB::connection('trainee')->table('trainee_outbox_messages')->firstOrFail();

    expect($message)->not->toBeNull()
        ->and($message->event_name)->toBe('trainee.trainee_invited')
        ->and($message->status)->toBe('pending')
        ->and($message->correlation_id)->toBe($correlation->toString());

    $payload = json_decode((string) $message->payload, true, 512, JSON_THROW_ON_ERROR);

    expect($payload['trainee_id'])->toBe(uuid(1)->toString())
        ->and($payload['course_id'])->toBe(uuid(2)->toString())
        ->and($payload['enrollment_id'])->toBe(uuid(3)->toString());
});

it('refuses a second account on one address', function (): void {
    invite(uuid(1));

    expect(fn () => invite(uuid(2)))
        ->toThrow(EmailAlreadyInUse::class);

    expect(DB::connection('trainee')->table('trainees')->count())->toBe(1);
});

it('does nothing when the same invitation is dispatched twice', function (): void {
    invite(uuid(1));

    invite(uuid(1));

    expect(DB::connection('trainee')->table('trainees')->count())->toBe(1);

    Mail::assertSent(InvitationMail::class, 1);
});

it('accepts the invitation once, storing a hash a login can verify', function (): void {
    invite(uuid(1));

    $token = InvitationToken::fromSecret(mailedSecret());

    $chosen = 'een-heel-lang-wachtwoord';

    app(EventDispatcher::class)->dispatch(new InvitationAcceptanceRequested(
        uuid(91),
        at('2026-01-01 10:00:00'),
        $token,
        $chosen,
    ));

    $row = DB::connection('trainee')->table('trainees')->firstOrFail();

    expect($row->status)->toBe('active')
        ->and($row->activated_at)->toStartWith('2026-01-01 10:00:00')
        ->and(Hash::check($chosen, (string) identityHash('anna@example.com')))->toBeTrue()
        ->and((string) identityHash('anna@example.com'))->not->toContain($chosen)
        ->and($row->invitation_token_hash)->toMatch('/^[0-9a-f]{64}$/')
        // Ordered by when the fact happened, never by the order a storage engine
        // happens to return: the invitation is the earlier fact and the outbox is
        // written in the order the aggregates recorded them.
        ->and(DB::connection('trainee')->table('trainee_outbox_messages')->orderBy('occurred_at')->pluck('event_name')->all())
        ->toBe(['trainee.trainee_invited', 'trainee.invitation_accepted']);
});

it('refuses the link a second time', function (): void {
    invite(uuid(1));

    $token = InvitationToken::fromSecret(mailedSecret());

    app(EventDispatcher::class)->dispatch(new InvitationAcceptanceRequested(uuid(91), at('2026-01-01 10:00:00'), $token, 'een-heel-lang-wachtwoord'));

    expect(fn () => app(EventDispatcher::class)->dispatch(
        new InvitationAcceptanceRequested(uuid(92), at('2026-01-01 10:05:00'), $token, 'nog-een-wachtwoord'),
    ))->toThrow(InvitationAlreadyUsed::class);
});

it('refuses a token that was never issued', function (): void {
    expect(fn () => app(EventDispatcher::class)->dispatch(
        new InvitationAcceptanceRequested(uuid(91), at('2026-01-01 10:00:00'), InvitationToken::mint(), 'een-heel-lang-wachtwoord'),
    ))->toThrow(InvitationNotFound::class);
});

it('reissues: the new link works, the one in the first mail does not', function (): void {
    invite(uuid(1));

    $first = InvitationToken::fromSecret(mailedSecret());

    app(EventDispatcher::class)->dispatch(new InvitationResendRequested(uuid(93), at('2026-01-04 09:00:00'), 'anna@example.com'));

    $second = InvitationToken::fromSecret(mailedSecret('last'));

    expect($second->hash())->not->toBe($first->hash())
        ->and(DB::connection('trainee')->table('trainees')->firstOrFail()->invitation_token_hash)->toBe($second->hash());

    expect(fn () => app(EventDispatcher::class)->dispatch(
        new InvitationAcceptanceRequested(uuid(94), at('2026-01-04 10:00:00'), $first, 'een-heel-lang-wachtwoord'),
    ))->toThrow(InvitationNotFound::class);

    app(EventDispatcher::class)->dispatch(new InvitationAcceptanceRequested(uuid(95), at('2026-01-04 10:00:00'), $second, 'een-heel-lang-wachtwoord'));

    expect(DB::connection('trainee')->table('trainees')->firstOrFail()->status)->toBe('active');
});

it('says nothing and mails nothing for an address it does not know', function (): void {
    app(EventDispatcher::class)->dispatch(new InvitationResendRequested(uuid(93), at('2026-01-04 09:00:00'), 'nobody@example.com'));

    expect(DB::connection('trainee')->table('trainees')->count())->toBe(0);

    Mail::assertNothingSent();
});

it('mails nothing to an account that is already active', function (): void {
    invite(uuid(1));

    $token = InvitationToken::fromSecret(mailedSecret());

    app(EventDispatcher::class)->dispatch(new InvitationAcceptanceRequested(uuid(91), at('2026-01-01 10:00:00'), $token, 'een-heel-lang-wachtwoord'));

    Mail::fake();

    app(EventDispatcher::class)->dispatch(new InvitationResendRequested(uuid(93), at('2026-01-04 09:00:00'), 'anna@example.com'));

    Mail::assertNothingSent();
});

/*
 * The hand-over itself: Trainee's outbox row, relayed, becomes an enrollment in
 * Enrollment's schema without either context importing the other.
 */

it('turns the relaid invitation into an enrollment for the reserved seat', function (): void {
    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');

    invite(uuid(1), 'anna@example.com', uuid(2), uuid(3));

    Artisan::call('trainee:outbox:relay');

    $enrollment = DB::connection('enrollment')->table('enrollments')->firstOrFail();

    expect($enrollment)->not->toBeNull()
        ->and($enrollment->id)->toBe(uuid(3)->toString())
        ->and($enrollment->learner_id)->toBe(uuid(1)->toString())
        ->and($enrollment->learner_name)->toBe('Anna de Vries')
        ->and($enrollment->course_id)->toBe(uuid(2)->toString())
        ->and($enrollment->status)->toBe('active')
        ->and(DB::connection('trainee')->table('trainee_outbox_messages')->firstOrFail()->status)->toBe('dispatched');
});

it('enrols once, however often the message is relayed', function (): void {
    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');

    invite(uuid(1), 'anna@example.com', uuid(2), uuid(3));

    Artisan::call('trainee:outbox:relay');

    // A redelivery is what the outbox promises can happen: the message is put back to
    // pending and relayed again, and the listener finds the enrollment it already made.
    DB::connection('trainee')->table('trainee_outbox_messages')->update(['status' => 'pending']);

    Artisan::call('trainee:outbox:relay');

    expect(DB::connection('enrollment')->table('enrollments')->count())->toBe(1)
        ->and(DB::connection('trainee')->table('trainee_outbox_messages')->firstOrFail()->attempts)->toBe(2);
});

it('marks the message failed when Enrollment refuses the course', function (): void {
    // No curriculum at all: the course was never published, so the seat cannot exist.
    // A refusal is not a timing problem - waiting will not publish the course - so the
    // relay records it and stops, instead of climbing an attempt count forever.
    invite(uuid(1), 'anna@example.com', uuid(2), uuid(3));

    expect(Artisan::call('trainee:outbox:relay'))->toBe(0)
        ->and(Artisan::output())->toContain('Published 0 trainee outbox message(s), 1 failed this pass.');

    $message = DB::connection('trainee')->table('trainee_outbox_messages')->firstOrFail();

    expect($message->status)->toBe('failed')
        ->and($message->attempts)->toBe(1)
        ->and($message->last_error)->toContain('course_not_published')
        ->and($message->failed_at)->not->toBeNull()
        ->and(DB::connection('enrollment')->table('enrollments')->count())->toBe(0);
});
