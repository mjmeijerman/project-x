<?php

declare(strict_types=1);

use App\Http\Support\TwoFactorGate;
use Vakproef\Shared\Domain\Account\Audience;

/*
 * The two ways out.
 *
 * Signing out is not a failure, so both doors answer the front door of the product and
 * not the login page: the person asked to leave and is told to prove themselves again.
 * And one browser holds two doors - the panel tab and the learner tab - so leaving one
 * is not leaving both. The per-door rule that the two-tabs work pinned on the way in is
 * pinned here on the way out, and the impersonation exit keeps its own behaviour.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptySharedSchema();
});

/**
 * One browser, both doors signed in and both factors answered.
 *
 * The pass is written as the map the application writes it to: one slot per door, each
 * holding the account it belongs to. A single flag would answer for both doors, which is
 * the thing these tests must be able to tell apart.
 *
 * @return array{0: mixed, 1: mixed}
 */
function bothDoors(): array
{
    $admin = anAdmin();
    $trainee = aTrainee();

    test()->actingAsWithoutSecondFactor($admin, 'admin')
        ->actingAsWithoutSecondFactor($trainee, 'trainee');

    app('session')->put(TwoFactorGate::PASSED, [
        Audience::Admin->value => (string) $admin->id,
        Audience::Trainee->value => (string) $trainee->getKey(),
    ]);

    return [$admin, $trainee];
}

it('ends a learner sign-out at the front door, and the shell is closed afterwards', function (): void {
    $trainee = aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');

    $this->actingAs($trainee, 'trainee');

    $this->post('/logout')->assertRedirect('/');

    $this->assertGuest('trainee');
    $this->get('/mijn-cursussen')->assertRedirect('/login');

    // The page the redirect points at is the public one, and it answers for a visitor
    // who is not signed in at all.
    $this->get('/')->assertOk();
});

it('ends an administrator sign-out at the front door, and the panel is closed afterwards', function (): void {
    $admin = anAdmin();

    $this->actingAs($admin, 'admin');

    $this->post('/admin/logout')->assertRedirect('/');

    $this->assertGuest('admin');
    $this->get('/admin')->assertRedirect();
    $this->get('/')->assertOk();
});

it('leaves the learner signed in when the administrator signs out of the panel', function (): void {
    [$admin, $trainee] = bothDoors();

    $this->get('/admin')->assertOk();
    $this->get('/mijn-cursussen')->assertOk();

    $this->post('/admin/logout')->assertRedirect('/');

    $this->assertGuest('admin');
    $this->assertAuthenticatedAs($trainee, 'trainee');

    // The learner's own login and its answered factor are exactly where they were: the
    // admin door's pass went with the admin door, and no further.
    $this->get('/mijn-cursussen')->assertOk();

    expect(session(TwoFactorGate::PASSED))->toBe([
        Audience::Trainee->value => (string) $trainee->getKey(),
    ]);
});

it('leaves the administrator signed in when a learner signs out of the shell', function (): void {
    [$admin, $trainee] = bothDoors();

    $this->post('/logout')->assertRedirect('/');

    $this->assertGuest('trainee');
    $this->assertAuthenticatedAs($admin, 'admin');

    $this->get('/admin')->assertOk();

    expect(session(TwoFactorGate::PASSED))->toBe([
        Audience::Admin->value => (string) $admin->id,
    ]);
});

it('still returns to the panel when the borrowed session ends', function (): void {
    $trainee = aTrainee();

    $this->actingAs($trainee, 'trainee');

    $this->app['session']->put('impersonator_id', '1');

    // Going back to the administrator is not a logout: the panel owns that exit, with
    // its own route and its own audit row, and this branch must not grow a second one.
    $this->post('/logout')->assertRedirect(route('admin.impersonate.stop'));
});

it('challenges the next sign-in again, because the pass went with the login', function (): void {
    $trainee = aTrainee();

    $this->actingAs($trainee, 'trainee');

    expect(session(TwoFactorGate::PASSED))->not->toBeNull();

    $this->post('/logout')->assertRedirect('/');

    expect(session(TwoFactorGate::PASSED))->toBeNull();
});
