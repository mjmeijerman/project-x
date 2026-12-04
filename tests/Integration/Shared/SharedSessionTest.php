<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Auth;

/*
 * One sign-in, both doors - and nothing more than that.
 *
 * A person who teaches and also follows a course has two roles and one password, so the
 * second door must not be a second login form. What it must not become either is a gate
 * that opens for somebody who holds only one role, or a session that survives an
 * impersonation: the tests below are the fence around both.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyTraineeSchema();
});

it('opens the panel for a learner who is an admin, on the password they typed once', function (): void {
    $admin = anAdmin('beheer@example.com');
    $trainee = aTrainee('beheer@example.com');

    expect($trainee->identity_id)->toBe($admin->identity_id);

    expect(Auth::guard('trainee')->attempt([
        'email' => 'beheer@example.com',
        'password' => 'geheim',
    ]))->toBeTrue();

    expect(Auth::guard('trainee')->id())->toBe((string) $trainee->getKey())
        ->and(Auth::guard('admin')->id())->toBe($admin->getKey());
});

it('opens the learner door for an admin who is a learner, on the same password', function (): void {
    $admin = anAdmin('beheer@example.com');
    $trainee = aTrainee('beheer@example.com');

    expect(Auth::guard('admin')->attempt([
        'email' => 'beheer@example.com',
        'password' => 'geheim',
    ]))->toBeTrue();

    expect(Auth::guard('admin')->id())->toBe($admin->getKey())
        ->and(Auth::guard('trainee')->id())->toBe((string) $trainee->getKey());
});

it('leaves the other door shut for a person who holds only the one role', function (): void {
    aTrainee('anna@example.com');

    expect(Auth::guard('trainee')->attempt([
        'email' => 'anna@example.com',
        'password' => 'een-heel-lang-wachtwoord',
    ]))->toBeTrue();

    expect(Auth::guard('admin')->check())->toBeFalse();
});

it('does not open the panel behind a borrowed learner session', function (): void {
    $admin = anAdmin('beheer@example.com');
    $trainee = aTrainee('beheer@example.com');

    // What the panel writes when it stands in for somebody: this session is the learner's,
    // and the admin behind it must not be signed in by the learner's own sign-in.
    session()->put('impersonator_id', (string) $admin->getKey());

    Auth::guard('trainee')->loginUsingId((string) $trainee->getKey());

    expect(Auth::guard('trainee')->id())->toBe((string) $trainee->getKey())
        ->and(Auth::guard('admin')->check())->toBeFalse();
});
