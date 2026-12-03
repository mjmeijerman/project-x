<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Email;
use Vakproef\Trainee\Domain\Event\InvitationAccepted;
use Vakproef\Trainee\Domain\Event\InvitationReissued;
use Vakproef\Trainee\Domain\Event\TraineeInvited;
use Vakproef\Trainee\Domain\Exception\EmailAlreadyInUse;
use Vakproef\Trainee\Domain\Exception\InvalidEmail;
use Vakproef\Trainee\Domain\Exception\InvalidTraineeName;
use Vakproef\Trainee\Domain\Exception\InvitationAlreadyUsed;
use Vakproef\Trainee\Domain\Exception\InvitationExpired;
use Vakproef\Trainee\Domain\Exception\InvitationNotFound;
use Vakproef\Trainee\Domain\Exception\TraineeAlreadyActive;
use Vakproef\Trainee\Domain\InvitationToken;
use Vakproef\Trainee\Domain\Trainee;
use Vakproef\Trainee\Domain\TraineeStatus;

/*
 * The invitation is the only way an account comes into existence, and the whole point
 * of the aggregate is that "invited", "expired", "used" and "active" cannot disagree:
 * they are one row and one method.
 */

function anInvited(InvitationToken $token, string $moment = '2026-01-01 09:00:00'): Trainee
{
    return Trainee::invite(
        uuid(1),
        'Anna de Vries',
        Email::fromString('anna@example.com'),
        uuid(2),
        uuid(3),
        $token,
        at($moment),
    );
}

it('invites with an expiry 48 hours out and records the fact with the reserved seat', function (): void {
    $trainee = anInvited(InvitationToken::mint());

    $events = $trainee->pullEvents();

    expect($trainee->status())->toBe(TraineeStatus::Invited)
        ->and($trainee->passwordHash())->toBeNull()
        ->and($trainee->invitationExpiresAt())->toEqual(at('2026-01-03 09:00:00'))
        ->and($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(TraineeInvited::class)
        ->and($events[0]->payload()['enrollment_id'])->toBe(uuid(3)->toString())
        ->and($events[0]->payload()['course_id'])->toBe(uuid(2)->toString());
});

it('refuses a name that is too short or too long', function (): void {
    $token = InvitationToken::mint();

    expect(fn () => Trainee::invite(uuid(1), 'A', Email::fromString('a@example.com'), null, null, $token, at('2026-01-01 09:00:00')))
        ->toThrow(InvalidTraineeName::class);

    expect(fn () => Trainee::invite(uuid(1), str_repeat('a', 121), Email::fromString('a@example.com'), null, null, $token, at('2026-01-01 09:00:00')))
        ->toThrow(InvalidTraineeName::class);
});

it('trims the name it stores', function (): void {
    $trainee = Trainee::invite(uuid(1), '  Anna de Vries  ', Email::fromString('anna@example.com'), null, null, InvitationToken::mint(), at('2026-01-01 09:00:00'));

    expect($trainee->name())->toBe('Anna de Vries');
});

it('accepts once: the password hash lands, the status turns active, and a fact is recorded', function (): void {
    $token = InvitationToken::mint();
    $trainee = anInvited($token);
    $trainee->pullEvents();

    $trainee->accept($token, '$2y$04$abcdefghijklmnopqrstuv', at('2026-01-02 09:00:00'));

    $events = $trainee->pullEvents();

    expect($trainee->status())->toBe(TraineeStatus::Active)
        ->and($trainee->passwordHash())->toBe('$2y$04$abcdefghijklmnopqrstuv')
        ->and($trainee->activatedAt())->toEqual(at('2026-01-02 09:00:00'))
        ->and($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(InvitationAccepted::class);
});

it('refuses a second use of the same invitation', function (): void {
    $token = InvitationToken::mint();
    $trainee = anInvited($token);

    $trainee->accept($token, '$2y$04$abcdefghijklmnopqrstuv', at('2026-01-02 09:00:00'));

    expect(fn () => $trainee->accept($token, '$2y$04$zyxwvutsrqponmlkjihgfe', at('2026-01-02 09:05:00')))
        ->toThrow(InvitationAlreadyUsed::class);
});

it('refuses a token that is not the one on the row', function (): void {
    $trainee = anInvited(InvitationToken::mint());

    expect(fn () => $trainee->accept(InvitationToken::mint(), '$2y$04$abcdefghijklmnopqrstuv', at('2026-01-02 09:00:00')))
        ->toThrow(InvitationNotFound::class);
});

it('refuses an invitation that ran out', function (): void {
    $token = InvitationToken::mint();
    $trainee = anInvited($token);

    expect($trainee->isExpiredAt(at('2026-01-03 08:59:59')))->toBeFalse()
        ->and($trainee->isExpiredAt(at('2026-01-03 09:00:00')))->toBeTrue();

    expect(fn () => $trainee->accept($token, '$2y$04$abcdefghijklmnopqrstuv', at('2026-01-03 09:00:01')))
        ->toThrow(InvitationExpired::class);
});

it('needs a password hash to accept anything', function (): void {
    $token = InvitationToken::mint();
    $trainee = anInvited($token);

    expect(fn () => $trainee->accept($token, '  ', at('2026-01-02 09:00:00')))
        ->toThrow(InvalidArgumentException::class);
});

it('reissues a link and kills the previous one', function (): void {
    $old = InvitationToken::mint();
    $trainee = anInvited($old);
    $trainee->pullEvents();

    $new = InvitationToken::mint();
    $trainee->reissue($new, at('2026-01-04 09:00:00'));

    $events = $trainee->pullEvents();

    expect($trainee->invitationTokenHash())->toBe($new->hash())
        ->and($trainee->invitationExpiresAt())->toEqual(at('2026-01-06 09:00:00'))
        ->and($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(InvitationReissued::class);

    expect(fn () => $trainee->accept($old, '$2y$04$abcdefghijklmnopqrstuv', at('2026-01-04 10:00:00')))
        ->toThrow(InvitationNotFound::class);

    $trainee->accept($new, '$2y$04$abcdefghijklmnopqrstuv', at('2026-01-04 10:00:00'));

    expect($trainee->status())->toBe(TraineeStatus::Active);
});

it('refuses to reissue for an account that is already active', function (): void {
    $token = InvitationToken::mint();
    $trainee = anInvited($token);
    $trainee->accept($token, '$2y$04$abcdefghijklmnopqrstuv', at('2026-01-02 09:00:00'));

    expect(fn () => $trainee->reissue(InvitationToken::mint(), at('2026-01-04 09:00:00')))
        ->toThrow(TraineeAlreadyActive::class);
});

/*
 * The token itself: 32 random bytes, hex, and only its sha256 is ever stored.
 */

it('mints a token whose secret is not its hash', function (): void {
    $token = InvitationToken::mint();

    expect($token->secret())->toMatch('/^[0-9a-f]{64}$/')
        ->and($token->hash())->toMatch('/^[0-9a-f]{64}$/')
        ->and($token->hash())->toBe(hash('sha256', $token->secret()))
        ->and($token->secret())->not->toBe($token->hash());
});

it('rebuilds the same hash from a secret that arrives in a url', function (): void {
    $token = InvitationToken::mint();

    expect(InvitationToken::fromSecret($token->secret())->hash())->toBe($token->hash())
        ->and(InvitationToken::hashOf($token->secret()))->toBe($token->hash());
});

/*
 * The value objects around it.
 */

it('lowercases and validates an email address', function (): void {
    expect(Email::fromString('  Anna@Example.COM ')->toString())->toBe('anna@example.com');

    expect(fn () => Email::fromString('anna'))->toThrow(InvalidEmail::class);
    expect(fn () => Email::fromString(str_repeat('a', 250).'@example.com'))->toThrow(InvalidEmail::class);
});

it('compares two addresses case-insensitively', function (): void {
    expect(Email::fromString('Anna@Example.com')->equals(Email::fromString('anna@example.com')))->toBeTrue();
});

it('lets a duplicate address be an error with the address in it', function (): void {
    $exception = EmailAlreadyInUse::for(Email::fromString('anna@example.com'));

    expect($exception->errorCode())->toBe('email_already_in_use')
        ->and($exception->getMessage())->toContain('anna@example.com');
});

it('carries every trainee error code the language files have to answer', function (): void {
    $codes = [
        InvalidEmail::becauseItIsNotAnAddress('anna')->errorCode(),
        InvalidTraineeName::becauseItIsTooShort('A')->errorCode(),
        InvitationNotFound::forToken(InvitationToken::mint()->hash())->errorCode(),
        InvitationExpired::for(Email::fromString('anna@example.com'))->errorCode(),
        InvitationAlreadyUsed::for(Email::fromString('anna@example.com'))->errorCode(),
        TraineeAlreadyActive::for(Email::fromString('anna@example.com'))->errorCode(),
        EmailAlreadyInUse::for(Email::fromString('anna@example.com'))->errorCode(),
    ];

    expect($codes)->toBe([
        'invalid_email',
        'invalid_trainee_name',
        'invitation_not_found',
        'invitation_expired',
        'invitation_already_used',
        'trainee_already_active',
        'email_already_in_use',
    ]);
});

it('keeps a course and its enrollment optional, because a trainee can exist without one', function (): void {
    $trainee = Trainee::invite(uuid(1), 'Anna de Vries', Email::fromString('anna@example.com'), null, null, InvitationToken::mint(), at('2026-01-01 09:00:00'));

    expect($trainee->courseId())->toBeNull()
        ->and($trainee->enrollmentId())->toBeNull()
        ->and($trainee->pullEvents()[0]->payload()['enrollment_id'])->toBeNull();
});

it('keeps the events it has handed over', function (): void {
    $trainee = anInvited(InvitationToken::mint());

    expect($trainee->pullEvents())->toHaveCount(1)
        ->and($trainee->pullEvents())->toBe([]);
});

it('starts with an id it was given, not one it invents', function (): void {
    $trainee = anInvited(InvitationToken::mint());

    expect($trainee->id()->toString())->toBe(uuid(1)->toString());
});

it('exposes the ids it was invited with', function (): void {
    $trainee = anInvited(InvitationToken::mint());

    expect($trainee->courseId()?->toString())->toBe(uuid(2)->toString())
        ->and($trainee->enrollmentId()?->toString())->toBe(uuid(3)->toString())
        ->and($trainee->invitedAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($trainee->activatedAt())->toBeNull()
        ->and(Id::fromString($trainee->id()->toString())->equals($trainee->id()))->toBeTrue();
});
