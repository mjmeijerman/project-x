<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Account\AccountRemoval;
use Vakproef\Shared\Domain\Account\Admin;
use Vakproef\Shared\Domain\Event\AdminAccessRevoked;
use Vakproef\Shared\Domain\Event\AdminDeleted;
use Vakproef\Shared\Domain\Event\AdminRemovalRequested;
use Vakproef\Shared\Domain\Exception\RemovalConfirmationMismatch;
use Vakproef\Shared\Domain\Exception\SelfRemovalRefused;
use Vakproef\Shared\Domain\Id;

/*
 * What an admin account may do to itself, and what the two verbs leave behind.
 *
 * The aggregate is the only place that decides this: the panel asks, the command loads
 * the row and calls one method, and the method either records exactly one fact or throws
 * a named refusal. "Revoke twice" is not an error - it is the same fact once.
 */

function anAdminAccount(): Admin
{
    return Admin::reconstitute(
        id: '7',
        name: 'Beheer',
        email: 'beheer@example.test',
        passwordHash: '$2y$04$abcdefghijklmnopqrstuv',
        rememberToken: 'remember-me',
        revokedAt: null,
        deletedAt: null,
    );
}

it('refuses to let an admin take their own account away', function (): void {
    $admin = anAdminAccount();

    expect(fn () => $admin->assertCanBeRemovedBy('7'))
        ->toThrow(SelfRemovalRefused::class);

    expect($admin->pullEvents())->toBe([]);
});

it('lets another admin do it, and records one fact per revoke', function (): void {
    $admin = anAdminAccount();

    $admin->assertCanBeRemovedBy('9');
    $admin->revoke(at('2026-01-02 09:00:00'));

    // A second press is the same fact once: the aggregate is idempotent, so a replayed
    // command cannot produce a second outbox row.
    $admin->revoke(at('2026-01-02 10:00:00'));

    expect($admin->pullEvents())->toHaveCount(1)
        ->and($admin->pullEvents())->toBe([]);

    $admin->revoke(at('2026-01-02 11:00:00'));

    expect($admin->revokedAt()?->format(DATE_ATOM))->toBe('2026-01-02T09:00:00+00:00')
        ->and($admin->rememberToken())->toBeNull()
        ->and($admin->isActive())->toBeFalse();
});

it('revokes before it deletes, and records the deletion and not a second revoke', function (): void {
    $admin = anAdminAccount();
    $admin->pullEvents();

    $admin->deletePerson('Verwijderde beheerder', '$2y$04$disabled', at('2026-01-02 09:00:00'));

    expect($admin->pullEvents())->toHaveCount(1)
        ->and($admin->pullEvents())->toBe([])
        ->and($admin->name())->toBe('Verwijderde beheerder')
        ->and($admin->email())->toBe('verwijderd-7@verwijderd.invalid')
        ->and($admin->passwordHash())->toBe('$2y$04$disabled')
        ->and($admin->isDeleted())->toBeTrue()
        ->and($admin->isActive())->toBeFalse();
});

it('compares the typed address with the stored one, whatever the case', function (): void {
    $admin = anAdminAccount();

    $admin->assertConfirmationMatches('  Beheer@Example.Test ');

    expect(fn () => $admin->assertConfirmationMatches('iemand-anders@example.test'))
        ->toThrow(RemovalConfirmationMismatch::class);
});

it('names the facts it records, so the outbox has a label per event', function (): void {
    $admin = anAdminAccount();
    $admin->pullEvents();
    $admin->revoke(at('2026-01-02 09:00:00'));

    $revoked = $admin->pullEvents()[0] ?? null;

    expect($revoked)->toBeInstanceOf(AdminAccessRevoked::class)
        ->and($revoked?->eventName())->toBe('admin.access_revoked');

    $deleted = anAdminAccount();
    $deleted->pullEvents();
    $deleted->deletePerson('Verwijderde beheerder', '$2y$04$disabled', at('2026-01-02 09:00:00'));

    expect($deleted->pullEvents()[0] ?? null)->toBeInstanceOf(AdminDeleted::class);
});

it('deletes the person once, however many times it is asked', function (): void {
    $admin = anAdminAccount();
    $admin->pullEvents();

    $admin->deletePerson('Verwijderde beheerder', '$2y$04$disabled', at('2026-01-02 09:00:00'));
    $admin->pullEvents();

    // A replayed delete is not a second removal, and it does not overwrite the first
    // timestamp: the tombstone is written once.
    $admin->deletePerson('Iemand anders', '$2y$04$other', at('2026-01-03 09:00:00'));

    expect($admin->pullEvents())->toBe([])
        ->and($admin->name())->toBe('Verwijderde beheerder')
        ->and($admin->deletedAt()?->format(DATE_ATOM))->toBe('2026-01-02T09:00:00+00:00');
});

it('carries the name and the address on a revoke, and only the id on a delete', function (): void {
    $revoked = anAdminAccount();
    $revoked->pullEvents();
    $revoked->revoke(at('2026-01-02 09:00:00'));

    $fact = $revoked->pullEvents()[0];
    assert($fact instanceof AdminAccessRevoked);

    expect($fact->adminId())->toBe('7')
        ->and($fact->name())->toBe('Beheer')
        ->and($fact->email())->toBe('beheer@example.test')
        ->and($fact->occurredAt()->format(DATE_ATOM))->toBe('2026-01-02T09:00:00+00:00')
        ->and($fact->payload())->toBe([
            'admin_id' => '7',
            'name' => 'Beheer',
            'email' => 'beheer@example.test',
            'occurred_at' => '2026-01-02T09:00:00+00:00',
        ]);

    $deleted = anAdminAccount();
    $deleted->pullEvents();
    $deleted->deletePerson('Verwijderde beheerder', '$2y$04$disabled', at('2026-01-02 09:00:00'));

    $fact = $deleted->pullEvents()[0];
    assert($fact instanceof AdminDeleted);

    // A table nobody prunes must not become a second copy of the person it removed.
    expect($fact->adminId())->toBe('7')
        ->and($fact->payload())->toBe([
            'admin_id' => '7',
            'occurred_at' => '2026-01-02T09:00:00+00:00',
        ]);
});

it('asks for a removal in the open, with the verb and the address that was typed', function (): void {
    $requested = new AdminRemovalRequested(
        Id::generate(),
        at('2026-01-02 09:00:00'),
        '7',
        '9',
        AccountRemoval::Delete,
        'beheer@example.test',
    );

    expect($requested->eventName())->toBe('admin.removal_requested')
        ->and($requested->adminId())->toBe('7')
        ->and($requested->requestedBy())->toBe('9')
        ->and($requested->removal())->toBe(AccountRemoval::Delete)
        ->and($requested->confirmedEmail())->toBe('beheer@example.test')
        ->and($requested->payload())->toBe([
            'admin_id' => '7',
            'requested_by' => '9',
            'removal' => 'delete',
            'confirmed_email' => 'beheer@example.test',
            'occurred_at' => '2026-01-02T09:00:00+00:00',
        ]);
});
