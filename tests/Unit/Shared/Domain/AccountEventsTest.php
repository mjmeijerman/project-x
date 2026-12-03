<?php

declare(strict_types=1);

/*
 * The account events and the shared token, read directly: every accessor and every
 * payload field, because these are the rows another context and the outbox relay see.
 *
 * Pure PHP, no framework: an event is a value with a name and an array.
 */

use Vakproef\Shared\Domain\Account\AccountToken;
use Vakproef\Shared\Domain\Event\AdminImpersonationRequested;
use Vakproef\Shared\Domain\Event\AdminImpersonationStarted;
use Vakproef\Shared\Domain\Event\AdminImpersonationStopped;
use Vakproef\Shared\Domain\Event\AdminInvitationRequested;
use Vakproef\Shared\Domain\Event\AdminInvited;
use Vakproef\Shared\Domain\Event\AdminPasswordSet;
use Vakproef\Shared\Domain\Event\AdminPasswordSetRequested;
use Vakproef\Shared\Domain\Exception\AccountNotFound;
use Vakproef\Shared\Domain\Id;

function moment(): DateTimeImmutable
{
    return new DateTimeImmutable('2026-01-10 09:00:00');
}

it('carries the admin invitation intent, and its fact adds the expiry', function (): void {
    $eventId = Id::generate();

    $intent = new AdminInvitationRequested($eventId, moment(), '42', 'Sanne', 'sanne@example.test');
    $fact = new AdminInvited($eventId, moment(), '42', 'Sanne', 'sanne@example.test', moment()->add(new DateInterval('PT48H')));

    expect($intent->eventId())->toBe($eventId)
        ->and($intent->occurredAt())->toEqual(moment())
        ->and($intent->eventName())->toBe('admin.admin_invitation_requested')
        ->and($intent->adminId())->toBe('42')
        ->and($intent->name())->toBe('Sanne')
        ->and($intent->email())->toBe('sanne@example.test')
        ->and($intent->payload())->toMatchArray([
            'admin_id' => '42',
            'name' => 'Sanne',
            'email' => 'sanne@example.test',
            'occurred_at' => moment()->format(DATE_ATOM),
        ])
        ->and($fact->eventName())->toBe('admin.admin_invited')
        ->and($fact->adminId())->toBe('42')
        ->and($fact->name())->toBe('Sanne')
        ->and($fact->email())->toBe('sanne@example.test')
        ->and($fact->expiresAt())->toEqual(moment()->add(new DateInterval('PT48H')))
        ->and($fact->payload())->toHaveKeys(['admin_id', 'name', 'email', 'expires_at', 'occurred_at']);
});

it('carries the password intent with the hash and the fact with nothing else', function (): void {
    $intent = new AdminPasswordSetRequested(Id::generate(), moment(), '42', 'a-hash');
    $fact = new AdminPasswordSet(Id::generate(), moment(), '42');

    expect($intent->eventName())->toBe('admin.admin_password_set_requested')
        ->and($intent->adminId())->toBe('42')
        ->and($intent->passwordHash())->toBe('a-hash')
        ->and($intent->payload()['admin_id'])->toBe('42')
        ->and($fact->eventName())->toBe('admin.admin_password_set')
        ->and($fact->adminId())->toBe('42')
        ->and($fact->payload()['admin_id'])->toBe('42');
});

it('carries the impersonation request, start and stop', function (): void {
    $requested = new AdminImpersonationRequested(Id::generate(), moment(), '42', 'learner-1', true);
    $started = new AdminImpersonationStarted(Id::generate(), moment(), '42', 'learner-1');
    $stopped = new AdminImpersonationStopped(Id::generate(), moment(), '42', 'learner-1');

    expect($requested->eventName())->toBe('admin.admin_impersonation_requested')
        ->and($requested->adminId())->toBe('42')
        ->and($requested->traineeId())->toBe('learner-1')
        ->and($requested->isStopping())->toBeTrue()
        ->and($requested->payload()['stopping'])->toBeTrue()
        ->and($started->eventName())->toBe('admin.impersonation_started')
        ->and($started->adminId())->toBe('42')
        ->and($started->traineeId())->toBe('learner-1')
        ->and($started->payload()['trainee_id'])->toBe('learner-1')
        ->and($stopped->eventName())->toBe('admin.impersonation_stopped')
        ->and($stopped->adminId())->toBe('42')
        ->and($stopped->traineeId())->toBe('learner-1')
        ->and($stopped->payload()['occurred_at'])->toBe(moment()->format(DATE_ATOM));
});

it('derives the same token from a secret it was given, and expires in two days', function (): void {
    $token = AccountToken::fromSecret(str_repeat('ab', 32));

    expect($token->secret())->toBe(str_repeat('ab', 32))
        ->and($token->hash())->toBe(hash('sha256', str_repeat('ab', 32)))
        ->and((string) $token)->toBe(str_repeat('ab', 32))
        ->and(AccountToken::expiryFrom(moment()))->toEqual(moment()->add(new DateInterval('PT48H')));
});

it('names the audience in a missing account, never the account itself', function (): void {
    $error = AccountNotFound::forAudience('admin', '42');

    expect($error->errorCode())->toBe('account_not_found')
        ->and($error->getMessage())->toBe('No admin account matches id 42.');
});
