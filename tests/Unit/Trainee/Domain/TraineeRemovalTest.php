<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Exception\RemovalConfirmationMismatch;
use Vakproef\Trainee\Domain\Email;
use Vakproef\Trainee\Domain\Event\TraineeAccessRevoked;
use Vakproef\Trainee\Domain\Event\TraineeDeleted;
use Vakproef\Trainee\Domain\InvitationToken;
use Vakproef\Trainee\Domain\Trainee;
use Vakproef\Trainee\Domain\TraineeStatus;

/*
 * A learner losing their account, decided by the aggregate.
 *
 * Revoking is the reversible one: the row keeps its name, its address, its password and
 * its seat history, and only the invitation goes - a revoked account that still holds a
 * usable link would be a way back in. Deleting takes the person out: name, address and
 * password are replaced, and the address becomes one nobody owns.
 */

function anInvitedLearner(InvitationToken $token): Trainee
{
    $trainee = Trainee::invite(
        uuid(1),
        'Anna de Vries',
        Email::fromString('anna@example.com'),
        uuid(2),
        uuid(3),
        $token,
        at('2026-01-01 09:00:00'),
    );

    $trainee->pullEvents();

    return $trainee;
}

it('revokes access once, and forgets the invitation that was still open', function (): void {
    $trainee = anInvitedLearner(InvitationToken::mint());

    $trainee->revokeAccess(at('2026-01-02 09:00:00'));

    expect($trainee->pullEvents())->toHaveCount(1)
        ->and($trainee->pullEvents())->toBe([])
        ->and($trainee->revokedAt()?->format(DATE_ATOM))->toBe('2026-01-02T09:00:00+00:00')
        ->and($trainee->invitationTokenHash())->toBeNull()
        ->and($trainee->invitationExpiresAt())->toBeNull()
        ->and($trainee->maySignIn())->toBeFalse()
        ->and($trainee->name())->toBe('Anna de Vries')
        ->and($trainee->email()->toString())->toBe('anna@example.com')
        ->and($trainee->status())->toBe(TraineeStatus::Invited);

    $trainee->revokeAccess(at('2026-01-03 09:00:00'));

    expect($trainee->pullEvents())->toBe([])
        ->and($trainee->revokedAt()?->format(DATE_ATOM))->toBe('2026-01-02T09:00:00+00:00');
});

it('deletes the person, and records one fact with the id and nothing else', function (): void {
    $trainee = anInvitedLearner(InvitationToken::mint());

    $trainee->deletePerson('Verwijderde deelnemer', at('2026-01-02 09:00:00'));

    $fact = $trainee->pullEvents()[0] ?? null;

    expect($fact)->toBeInstanceOf(TraineeDeleted::class)
        ->and($fact?->eventName())->toBe('trainee.deleted')
        ->and($fact?->payload())->toHaveKey('trainee_id')
        ->and($fact?->payload())->not->toHaveKey('name')
        ->and($fact?->payload())->not->toHaveKey('email')
        ->and($trainee->name())->toBe('Verwijderde deelnemer')
        ->and($trainee->email()->toString())->toBe(Trainee::tombstoneEmail(uuid(1)))
        ->and($trainee->passwordHash())->toBeNull()
        ->and($trainee->isDeleted())->toBeTrue()
        ->and($trainee->maySignIn())->toBeFalse();
});

it('compares the typed address with the stored one, whatever the case', function (): void {
    $trainee = anInvitedLearner(InvitationToken::mint());

    $trainee->assertConfirmationMatches('  ANNA@example.com ');

    expect(fn () => $trainee->assertConfirmationMatches('bram@example.com'))
        ->toThrow(RemovalConfirmationMismatch::class);
});

it('names the revoke fact after the event the outbox labels', function (): void {
    $trainee = anInvitedLearner(InvitationToken::mint());
    $trainee->revokeAccess(at('2026-01-02 09:00:00'));

    $fact = $trainee->pullEvents()[0] ?? null;

    expect($fact)->toBeInstanceOf(TraineeAccessRevoked::class)
        ->and($fact?->eventName())->toBe('trainee.access_revoked')
        ->and($fact?->payload())->toHaveKey('email');
});
