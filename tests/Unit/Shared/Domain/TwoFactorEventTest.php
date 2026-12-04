<?php

declare(strict_types=1);

/*
 * The twelve second-factor events, read directly: every accessor and every payload field,
 * on both doors. These rows are what the outbox shows an operator and what the other
 * context receives, so "what does this event say" is a contract, not an implementation
 * detail - and the secret is on exactly the two intents that carry one.
 *
 * Pure PHP, no framework: an event is a value with a name and an array.
 */

use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Event\AdminTwoFactorCleared;
use Vakproef\Shared\Domain\Event\AdminTwoFactorClearRequested;
use Vakproef\Shared\Domain\Event\AdminTwoFactorEnrolled;
use Vakproef\Shared\Domain\Event\AdminTwoFactorEnrolmentRequested;
use Vakproef\Shared\Domain\Event\AdminTwoFactorMethodChanged;
use Vakproef\Shared\Domain\Event\AdminTwoFactorMethodChangeRequested;
use Vakproef\Shared\Domain\Exception\TwoFactorNotEnrolled;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorCleared;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorClearRequested;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorEnrolled;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorEnrolmentRequested;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorMethodChanged;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorMethodChangeRequested;

function twoFactorMoment(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-02-01 10:00:00');
}

it('carries an admin enrolment: the intent with the secret, the fact without it', function (): void {
    $eventId = Id::generate();

    $intent = new AdminTwoFactorEnrolmentRequested(
        $eventId,
        twoFactorMoment(),
        '42',
        TwoFactorMethod::App,
        'JBSWY3DPEHPK3PXP',
        twoFactorMoment(),
        ['a-hash', 'b-hash'],
    );
    $fact = new AdminTwoFactorEnrolled($eventId, twoFactorMoment(), '42', TwoFactorMethod::App, twoFactorMoment());

    expect($intent->eventId())->toBe($eventId)
        ->and($intent->occurredAt())->toEqual(twoFactorMoment())
        ->and($intent->eventName())->toBe('admin.two_factor_enrolment_requested')
        ->and($intent->adminId())->toBe('42')
        ->and($intent->method())->toBe(TwoFactorMethod::App)
        ->and($intent->secret())->toBe('JBSWY3DPEHPK3PXP')
        ->and($intent->confirmedAt())->toEqual(twoFactorMoment())
        ->and($intent->recoveryCodeHashes())->toBe(['a-hash', 'b-hash'])
        // The secret and the recovery hashes travel to the handler through the accessors
        // above, never in the payload: the outbox page is read by an operator.
        ->and($intent->payload())->toHaveKeys(['admin_id', 'method', 'confirmed_at'])
        ->and($intent->payload())->not->toHaveKey('secret')
        ->and($fact->eventName())->toBe('admin.two_factor_enrolled')
        ->and($fact->adminId())->toBe('42')
        ->and($fact->method())->toBe(TwoFactorMethod::App)
        ->and($fact->confirmedAt())->toEqual(twoFactorMoment())
        ->and($fact->payload())->toMatchArray([
            'admin_id' => '42',
            'method' => 'app',
            'confirmed_at' => twoFactorMoment()->format(DATE_ATOM),
        ]);
});

it('carries a method change on the admin door, and keeps the new secret out of the facts', function (): void {
    $intent = new AdminTwoFactorMethodChangeRequested(
        Id::generate(),
        twoFactorMoment(),
        '42',
        TwoFactorMethod::Email,
        null,
        twoFactorMoment(),
        ['c-hash'],
    );
    $fact = new AdminTwoFactorMethodChanged(Id::generate(), twoFactorMoment(), '42', TwoFactorMethod::Email, twoFactorMoment());

    expect($intent->eventName())->toBe('admin.two_factor_method_change_requested')
        ->and($intent->adminId())->toBe('42')
        ->and($intent->method())->toBe(TwoFactorMethod::Email)
        ->and($intent->secret())->toBeNull()
        ->and($intent->confirmedAt())->toEqual(twoFactorMoment())
        ->and($intent->recoveryCodeHashes())->toBe(['c-hash'])
        ->and($intent->payload())->toMatchArray(['admin_id' => '42', 'method' => 'email'])
        ->and($fact->eventName())->toBe('admin.two_factor_method_changed')
        ->and($fact->adminId())->toBe('42')
        ->and($fact->method())->toBe(TwoFactorMethod::Email)
        ->and($fact->confirmedAt())->toEqual(twoFactorMoment())
        ->and($fact->payload())->toMatchArray(['admin_id' => '42', 'method' => 'email']);
});

it('carries an admin clear as intent and fact, with the reason kept apart from the actor', function (): void {
    $intent = new AdminTwoFactorClearRequested(Id::generate(), twoFactorMoment(), '42', '7', 'admin_cleared');
    $fact = new AdminTwoFactorCleared(Id::generate(), twoFactorMoment(), '42', '7', 'recovery_code_used');

    expect($intent->eventName())->toBe('admin.two_factor_clear_requested')
        ->and($intent->adminId())->toBe('42')
        ->and($intent->actorId())->toBe('7')
        ->and($intent->reason())->toBe('admin_cleared')
        ->and($intent->payload())->toMatchArray(['admin_id' => '42', 'actor_id' => '7', 'reason' => 'admin_cleared'])
        ->and($fact->eventName())->toBe('admin.two_factor_cleared')
        ->and($fact->adminId())->toBe('42')
        ->and($fact->actorId())->toBe('7')
        ->and($fact->reason())->toBe('recovery_code_used')
        ->and($fact->payload())->toMatchArray(['admin_id' => '42', 'actor_id' => '7', 'reason' => 'recovery_code_used']);
});

it('carries the same three stories on the trainee door', function (): void {
    $enrolment = new TraineeTwoFactorEnrolmentRequested(
        Id::generate(),
        twoFactorMoment(),
        't-1',
        TwoFactorMethod::Email,
        null,
        twoFactorMoment(),
        ['d-hash'],
    );
    $enrolled = new TraineeTwoFactorEnrolled(Id::generate(), twoFactorMoment(), 't-1', TwoFactorMethod::Email, twoFactorMoment());

    expect($enrolment->eventName())->toBe('trainee.two_factor_enrolment_requested')
        ->and($enrolment->traineeId())->toBe('t-1')
        ->and($enrolment->method())->toBe(TwoFactorMethod::Email)
        ->and($enrolment->secret())->toBeNull()
        ->and($enrolment->confirmedAt())->toEqual(twoFactorMoment())
        ->and($enrolment->recoveryCodeHashes())->toBe(['d-hash'])
        ->and($enrolment->payload())->toMatchArray(['trainee_id' => 't-1', 'method' => 'email'])
        ->and($enrolled->eventName())->toBe('trainee.two_factor_enrolled')
        ->and($enrolled->traineeId())->toBe('t-1')
        ->and($enrolled->method())->toBe(TwoFactorMethod::Email)
        ->and($enrolled->confirmedAt())->toEqual(twoFactorMoment())
        ->and($enrolled->payload())->toMatchArray(['trainee_id' => 't-1', 'method' => 'email']);
});

it('carries a trainee method change and a trainee clear', function (): void {
    $change = new TraineeTwoFactorMethodChangeRequested(
        Id::generate(),
        twoFactorMoment(),
        't-1',
        TwoFactorMethod::App,
        'JBSWY3DPEHPK3PXP',
        twoFactorMoment(),
        ['e-hash'],
    );
    $changed = new TraineeTwoFactorMethodChanged(Id::generate(), twoFactorMoment(), 't-1', TwoFactorMethod::App, twoFactorMoment());
    $clear = new TraineeTwoFactorClearRequested(Id::generate(), twoFactorMoment(), 't-1', '9', 'admin_cleared');
    $cleared = new TraineeTwoFactorCleared(Id::generate(), twoFactorMoment(), 't-1', '9', 'recovery_code_used');

    expect($change->eventName())->toBe('trainee.two_factor_method_change_requested')
        ->and($change->traineeId())->toBe('t-1')
        ->and($change->method())->toBe(TwoFactorMethod::App)
        ->and($change->secret())->toBe('JBSWY3DPEHPK3PXP')
        ->and($change->confirmedAt())->toEqual(twoFactorMoment())
        ->and($change->recoveryCodeHashes())->toBe(['e-hash'])
        ->and($change->payload())->toHaveKeys(['trainee_id', 'method', 'confirmed_at'])
        ->and($change->payload())->not->toHaveKey('secret')
        ->and($changed->eventName())->toBe('trainee.two_factor_method_changed')
        ->and($changed->traineeId())->toBe('t-1')
        ->and($changed->method())->toBe(TwoFactorMethod::App)
        ->and($changed->confirmedAt())->toEqual(twoFactorMoment())
        ->and($changed->payload())->toMatchArray(['trainee_id' => 't-1', 'method' => 'app'])
        ->and($clear->eventName())->toBe('trainee.two_factor_clear_requested')
        ->and($clear->traineeId())->toBe('t-1')
        ->and($clear->actorId())->toBe('9')
        ->and($clear->reason())->toBe('admin_cleared')
        ->and($clear->payload())->toMatchArray(['trainee_id' => 't-1', 'actor_id' => '9', 'reason' => 'admin_cleared'])
        ->and($cleared->eventName())->toBe('trainee.two_factor_cleared')
        ->and($cleared->traineeId())->toBe('t-1')
        ->and($cleared->actorId())->toBe('9')
        ->and($cleared->reason())->toBe('recovery_code_used')
        ->and($cleared->payload())->toMatchArray(['trainee_id' => 't-1', 'actor_id' => '9', 'reason' => 'recovery_code_used']);
});

it('names the state of an account that has no factor, in a sentence and a code', function (): void {
    $refusal = TwoFactorNotEnrolled::forAccount('42');

    expect($refusal->getMessage())->toBe('Account 42 has not enrolled a second factor.')
        ->and($refusal->errorCode())->toBe('two_factor_not_enrolled');
});
