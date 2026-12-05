<?php

declare(strict_types=1);

use App\Http\Support\OtherSessions;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Infrastructure\Mail\PasswordResetMail;

/*
 * A password change keeps this session and ends the others.
 *
 * People reset a password because somebody may have had it. A session that outlives the
 * reset is the hole the reset was opened for, so every other session of that account
 * ends - and the one that asked keeps its place, because a person who is already signed
 * in on this device is not signed out by their own recovery. The other door of the same
 * browser is a different account's session and is not touched.
 *
 * The session rows are the evidence: a `database` session store is what the deployed
 * stack uses, so these tests switch the driver on, write the rows the guard would have
 * written, and read back which of them survived.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptySharedSchema();

    Mail::fake();

    config(['session.driver' => 'database', 'session.table' => 'sessions']);

    DB::table('sessions')->delete();
});

/** The key the session guard writes for a door: `login_<audience>_<sha1 of the guard class>`. */
function guardKey(Audience $audience): string
{
    return 'login_'.$audience->value.'_'.sha1(SessionGuard::class);
}

/**
 * A session row as the database session handler writes it: base64 of the serialized data.
 *
 * `updateOrInsert`, because the request in this test has one of these ids already: the
 * row it wrote is the row the guard wrote, and a put would make the second one fail.
 */
function sessionRow(string $id, string $guardKey, string $accountId): void
{
    DB::table('sessions')->updateOrInsert(['id' => $id], [
        'id' => $id,
        'user_id' => null,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'pest',
        'payload' => base64_encode(serialize([$guardKey => $accountId])),
        'last_activity' => time(),
    ]);
}

/** The secret at the end of the reset link the mail carries. */
function resetLinkSecret(): string
{
    $secret = '';

    Mail::assertSent(PasswordResetMail::class, function (PasswordResetMail $mail) use (&$secret): bool {
        $secret = substr($mail->url, strrpos($mail->url, '/') + 1);

        return true;
    });

    return $secret;
}

it('keeps the session that changed the password and ends the account\'s other ones', function (): void {
    $trainee = aTrainee('leren@example.test', 'oud-wachtwoord-lang');

    $this->post(route('password.request.send'), ['email' => 'leren@example.test']);

    $secret = resetLinkSecret();

    // This browser is signed in, and so is a device that was used before it.
    $this->actingAs($trainee, 'trainee');

    sessionRow('eerder-apparaat', guardKey(Audience::Trainee), (string) $trainee->getKey());

    $this->post(route('password.reset.store', ['token' => $secret]), [
        'password' => 'nieuw-wachtwoord-lang',
        'password_confirmation' => 'nieuw-wachtwoord-lang',
    ])->assertRedirect(route('login'));

    // The device from before is signed out, and this one is not: the change was made
    // here, so this is the session the rule keeps.
    expect(DB::table('sessions')->where('id', 'eerder-apparaat')->exists())->toBeFalse();

    $this->assertAuthenticatedAs($trainee, 'trainee');
    $this->get('/mijn-cursussen')->assertOk();
});

it('keeps the session id it is given, and ends every other row of that account and that door', function (): void {
    $trainee = aTrainee('leren@example.test', 'oud-wachtwoord-lang');

    $id = (string) $trainee->getKey();

    sessionRow('deze', guardKey(Audience::Trainee), $id);
    sessionRow('die', guardKey(Audience::Trainee), $id);

    $ended = app(OtherSessions::class)->endFor(Audience::Trainee, $id, 'deze');

    expect($ended)->toBe(1)
        ->and(DB::table('sessions')->where('id', 'deze')->exists())->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'die')->exists())->toBeFalse();
});

it('leaves another account, and the other door, alone', function (): void {
    $trainee = aTrainee('leren@example.test', 'oud-wachtwoord-lang');
    $colleague = aTrainee('collega@example.test', 'een-heel-lang-wachtwoord');

    $this->post(route('password.request.send'), ['email' => 'leren@example.test']);

    $secret = resetLinkSecret();

    sessionRow('van-collega', guardKey(Audience::Trainee), (string) $colleague->getKey());
    sessionRow('van-mij', guardKey(Audience::Trainee), (string) $trainee->getKey());
    sessionRow('panel-van-mij', guardKey(Audience::Admin), (string) $trainee->getKey());

    $this->post(route('password.reset.store', ['token' => $secret]), [
        'password' => 'nieuw-wachtwoord-lang',
        'password_confirmation' => 'nieuw-wachtwoord-lang',
    ])->assertRedirect(route('login'));

    expect(DB::table('sessions')->where('id', 'van-mij')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'van-collega')->exists())->toBeTrue()
        // Same id, other door: the panel's own promise is per door, and this sweep is too.
        ->and(DB::table('sessions')->where('id', 'panel-van-mij')->exists())->toBeTrue();
});

it('says so, in the sentence the person reads next', function (): void {
    aTrainee('leren@example.test', 'oud-wachtwoord-lang');

    $this->post(route('password.request.send'), ['email' => 'leren@example.test']);

    $secret = resetLinkSecret();

    $this->post(route('password.reset.store', ['token' => $secret]), [
        'password' => 'nieuw-wachtwoord-lang',
        'password_confirmation' => 'nieuw-wachtwoord-lang',
    ]);

    expect(session('status'))->toBe(__('admin.reset.done'))
        ->and((string) __('admin.reset.done'))->toContain('apparaten')
        ->and((string) __('admin.reset.done'))->toContain('log in');
});

it('ends the sessions of an administrator whose panel password was reset', function (): void {
    $admin = anAdmin('beheer@example.test');

    $this->post(route('password.request.send'), ['email' => 'beheer@example.test']);

    $secret = resetLinkSecret();

    sessionRow('panel-van-beheer', guardKey(Audience::Admin), (string) $admin->id);

    $this->post(route('password.reset.store', ['token' => $secret]), [
        'password' => 'nieuw-beheerders-wachtwoord',
        'password_confirmation' => 'nieuw-beheerders-wachtwoord',
    ])->assertRedirect(route('filament.admin.auth.login'));

    expect(DB::table('sessions')->where('id', 'panel-van-beheer')->exists())->toBeFalse();
});
