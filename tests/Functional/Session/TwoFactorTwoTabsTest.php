<?php

declare(strict_types=1);

use App\Models\AdminUser;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\RecoveryCodes;
use Vakproef\Shared\Domain\Account\TotpVerifier;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;

/*
 * One browser, two accounts: the panel and the learner shell are two guards and one
 * session cookie, and the second factor is per door.
 *
 * The bug these tests exist for: signing in on one door forgot the other door's answer,
 * so switching tabs asked for a code again - and passing it there threw the first door
 * out. Each test here is one cookie store and two sign-ins; nothing is faked about the
 * session, because the session is the thing that was wrong.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptySharedSchema();
    emptyCatalogSchema();
});

/**
 * An app factor on that door, and the secret that answers it.
 */
function twoTabsFactor(Audience $audience, string $accountId, string $seed): string
{
    $secret = TotpVerifier::secretFromSeed($seed);

    app(TwoFactorAccounts::class)->enrol(
        $audience,
        $accountId,
        TwoFactorMethod::App,
        $secret,
        new DateTimeImmutable('now', new DateTimeZone('UTC')),
        [RecoveryCodes::hash('ABCDE-FGHJK')],
    );

    return $secret;
}

function twoTabsCode(string $secret): string
{
    return app(TotpVerifier::class)->codeAt($secret, new DateTimeImmutable('now', new DateTimeZone('UTC')));
}

/**
 * The panel's sign-in: the password step left this admin signed in but not passed, and
 * the gate is what turns that into a challenge.
 */
function twoTabsStartAdmin(AdminUser $admin, string $secret): void
{
    test()->actingAsWithoutSecondFactor($admin, 'admin')
        ->get('/admin')
        ->assertRedirect(route('two_factor.show'));

    test()->post(route('two_factor.verify'), ['code' => twoTabsCode($secret)])
        ->assertRedirect('/admin');
}

/**
 * The learner's sign-in, the way the browser does it: the form, then the code.
 */
function twoTabsSignInTrainee(string $secret): void
{
    test()->post('/login', ['email' => 'anna@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertRedirect(route('two_factor.show'));

    test()->post(route('two_factor.verify'), ['code' => twoTabsCode($secret)])
        ->assertRedirect('/mijn-cursussen');
}

it('keeps a passed admin and a passed trainee in one browser, admin first', function (): void {
    $admin = anAdmin();
    $adminSecret = twoTabsFactor(Audience::Admin, (string) $admin->id, 'beheer@example.com');

    twoTabsStartAdmin($admin, $adminSecret);

    $trainee = aTrainee();
    $traineeSecret = twoTabsFactor(Audience::Trainee, (string) $trainee->getKey(), 'anna@example.com');

    // Tab two: the learner door asks for its own code, and answering it is not an
    // answer on the admin's door.
    twoTabsSignInTrainee($traineeSecret);

    // Neither tab is sent back to the challenge, in any order.
    $this->get('/admin')->assertOk();
    $this->get('/mijn-cursussen')->assertOk();
    $this->get('/mijn-cursussen')->assertOk();
    $this->get('/admin')->assertOk();

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertAuthenticatedAs($trainee, 'trainee');
});

it('keeps a passed trainee and a passed admin in one browser, trainee first', function (): void {
    $trainee = aTrainee();
    $traineeSecret = twoTabsFactor(Audience::Trainee, (string) $trainee->getKey(), 'anna@example.com');

    twoTabsSignInTrainee($traineeSecret);

    $admin = anAdmin();
    $adminSecret = twoTabsFactor(Audience::Admin, (string) $admin->id, 'beheer@example.com');

    twoTabsStartAdmin($admin, $adminSecret);

    $this->get('/mijn-cursussen')->assertOk();
    $this->get('/admin')->assertOk();
    $this->get('/admin')->assertOk();
    $this->get('/mijn-cursussen')->assertOk();

    $this->assertAuthenticatedAs($trainee, 'trainee');
    $this->assertAuthenticatedAs($admin, 'admin');
});

it('still challenges an admin whose factor is not passed, with a passed trainee in the same browser', function (): void {
    $trainee = aTrainee();
    $traineeSecret = twoTabsFactor(Audience::Trainee, (string) $trainee->getKey(), 'anna@example.com');

    twoTabsSignInTrainee($traineeSecret);

    $admin = anAdmin();
    $adminSecret = twoTabsFactor(Audience::Admin, (string) $admin->id, 'beheer@example.com');

    // The admin door has a factor on file and has not answered it: the fix is per door,
    // not a pass that one door hands to the other.
    $this->actingAsWithoutSecondFactor($admin, 'admin')
        ->get('/admin')
        ->assertRedirect(route('two_factor.show'));

    $this->assertGuest('admin');

    // And the trainee is exactly where they were: a challenge on one door says nothing
    // about the other, so nothing about the trainee's session changed.
    $this->get('/mijn-cursussen')->assertOk();
    $this->assertAuthenticatedAs($trainee, 'trainee');

    // The admin still has to type the code before the panel opens.
    $this->post(route('two_factor.verify'), ['code' => twoTabsCode($adminSecret)])
        ->assertRedirect('/admin');

    $this->get('/admin')->assertOk();
    $this->get('/mijn-cursussen')->assertOk();
});
