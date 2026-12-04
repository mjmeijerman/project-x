<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\RecordingCommandBus;
use Tests\Support\RecordingEventDispatcher;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\RecoveryCodes;
use Vakproef\Shared\Domain\Account\TotpVerifier;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Event\AdminTwoFactorCleared;
use Vakproef\Shared\Domain\Event\AdminTwoFactorClearRequested;
use Vakproef\Shared\Domain\Event\AdminTwoFactorEnrolled;
use Vakproef\Shared\Domain\Event\AdminTwoFactorEnrolmentRequested;
use Vakproef\Shared\Domain\Event\AdminTwoFactorMethodChanged;
use Vakproef\Shared\Domain\Event\AdminTwoFactorMethodChangeRequested;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorEnrolled;
use Vakproef\Trainee\Domain\Event\TraineeTwoFactorEnrolmentRequested;

/*
 * The chain, enumerated: one intent, one command, one fact, per step of the feature.
 *
 * Written out rather than described, because the number of steps is the claim. A second
 * listener on an enrolment would break the first test here, which is the point; and the
 * outbox is checked next to it so a fact cannot be dispatched without being recorded.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptyCatalogSchema();
});

/**
 * @return array{RecordingEventDispatcher, RecordingCommandBus}
 */
function recordingTheChain(): array
{
    $events = new RecordingEventDispatcher(app(EventDispatcher::class));
    $commands = new RecordingCommandBus(app(CommandBus::class));

    app()->instance(EventDispatcher::class, $events);
    app()->instance(CommandBus::class, $commands);

    return [$events, $commands];
}

function hashOf(string $code): string
{
    return RecoveryCodes::hash($code);
}

it('enrols an admin in one intent, one command and one fact', function (): void {
    $admin = anAdmin('beheer@example.test');
    [$events, $commands] = recordingTheChain();

    app(EventDispatcher::class)->dispatch(new AdminTwoFactorEnrolmentRequested(
        Id::generate(),
        new DateTimeImmutable('2026-01-01 09:00:00'),
        (string) $admin->id,
        TwoFactorMethod::App,
        TotpVerifier::secretFromSeed('beheer@example.test'),
        new DateTimeImmutable('2026-01-01 09:00:00'),
        [hashOf('ABCDE-FGHJK')],
    ));

    expect($events->names())->toBe([AdminTwoFactorEnrolmentRequested::class, AdminTwoFactorEnrolled::class])
        ->and(count($commands->names()))->toBe(1)
        ->and($admin->refresh()->two_factor_method)->toBe('app')
        ->and(DB::connection('shared')->table('shared_outbox_messages')->pluck('event_name')->all())
        ->toBe(['admin.two_factor_enrolled']);
});

it('changes the method in one intent, one command and one fact, and leaves no secret behind', function (): void {
    $admin = anAdmin('beheer@example.test');

    app(TwoFactorAccounts::class)->enrol(
        Audience::Admin,
        (string) $admin->id,
        TwoFactorMethod::App,
        TotpVerifier::secretFromSeed('beheer@example.test'),
        new DateTimeImmutable('2026-01-01 09:00:00'),
        [hashOf('ABCDE-FGHJK')],
    );

    [$events] = recordingTheChain();

    app(EventDispatcher::class)->dispatch(new AdminTwoFactorMethodChangeRequested(
        Id::generate(),
        new DateTimeImmutable('2026-01-02 09:00:00'),
        (string) $admin->id,
        TwoFactorMethod::Email,
        null,
        new DateTimeImmutable('2026-01-02 09:00:00'),
        [hashOf('KLMNP-QRSTV')],
    ));

    expect($events->names())->toBe([AdminTwoFactorMethodChangeRequested::class, AdminTwoFactorMethodChanged::class]);

    $state = app(TwoFactorAccounts::class)->state(Audience::Admin, (string) $admin->id);

    // Switching to mail does not leave the old TOTP key on the row: the factor is one
    // method at a time, and an unused secret is a way in that nobody watches.
    expect($state?->method)->toBe(TwoFactorMethod::Email)
        ->and($state?->secret)->toBeNull()
        ->and($state?->accepts(hashOf('KLMNP-QRSTV')))->toBeTrue()
        ->and(DB::connection('shared')->table('shared_outbox_messages')->pluck('event_name')->all())
        ->toBe(['admin.two_factor_method_changed']);
});

it('clears an admin factor in one intent, one command and one fact', function (): void {
    $actor = anAdmin('beheer@example.test');
    $colleague = anAdmin('collega@example.test');

    app(TwoFactorAccounts::class)->enrol(
        Audience::Admin,
        (string) $colleague->id,
        TwoFactorMethod::App,
        TotpVerifier::secretFromSeed('collega@example.test'),
        new DateTimeImmutable('2026-01-01 09:00:00'),
        [],
    );

    [$events] = recordingTheChain();

    app(EventDispatcher::class)->dispatch(new AdminTwoFactorClearRequested(
        Id::generate(),
        new DateTimeImmutable('2026-01-02 09:00:00'),
        (string) $colleague->id,
        (string) $actor->id,
        'admin_cleared',
    ));

    expect($events->names())->toBe([AdminTwoFactorClearRequested::class, AdminTwoFactorCleared::class])
        ->and(app(TwoFactorAccounts::class)->state(Audience::Admin, (string) $colleague->id))->toBeNull()
        ->and(DB::connection('shared')->table('shared_outbox_messages')->pluck('event_name')->all())
        ->toBe(['admin.two_factor_cleared']);
});

it('enrols a trainee in one intent, one command and one fact, in the trainee outbox', function (): void {
    $trainee = aTrainee('anna@example.com');
    [$events] = recordingTheChain();

    app(EventDispatcher::class)->dispatch(new TraineeTwoFactorEnrolmentRequested(
        Id::generate(),
        new DateTimeImmutable('2026-01-01 09:00:00'),
        (string) $trainee->getKey(),
        TwoFactorMethod::App,
        TotpVerifier::secretFromSeed('anna@example.com'),
        new DateTimeImmutable('2026-01-01 09:00:00'),
        [hashOf('ABCDE-FGHJK')],
    ));

    expect($events->names())->toBe([TraineeTwoFactorEnrolmentRequested::class, TraineeTwoFactorEnrolled::class])
        ->and(DB::connection('trainee')->table('trainee_outbox_messages')->pluck('event_name')->all())
        ->toBe(['trainee.two_factor_enrolled']);
});
