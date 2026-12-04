<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\EmailCodeResult;
use Vakproef\Shared\Domain\Account\EmailCodes;
use Vakproef\Shared\Domain\Account\PendingEnrolment;
use Vakproef\Shared\Domain\Account\PendingTwoFactor;
use Vakproef\Shared\Domain\Account\RecoveryCodes;
use Vakproef\Shared\Domain\Account\TotpStepGuard;
use Vakproef\Shared\Domain\Account\TotpVerifier;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;

/*
 * The four pieces of state a sign-in leans on, against the real cache and the real rows.
 *
 * Every one of them is a claim with an expiry and a limit, and the limits are the point:
 * a mailed code that answers to an unlimited number of guesses is six digits of nothing,
 * a step that can be claimed twice is a code replayed inside its own window, and a
 * pending sign-in that never ends is a cookie worth stealing.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyTraineeSchema();
});

function secondFactorAccount(): string
{
    $trainee = aTrainee('anna@example.com');

    return (string) $trainee->getKey();
}

it('writes the factor on the row, reads it back, and clears it again', function (): void {
    $accounts = app(TwoFactorAccounts::class);
    $id = secondFactorAccount();
    $at = new DateTimeImmutable('2026-01-01 09:00:00', new DateTimeZone('UTC'));
    $codes = RecoveryCodes::hash('ABCDE-FGHJK');

    expect($accounts->state(Audience::Trainee, $id))->toBeNull()
        ->and($accounts->addressOf(Audience::Trainee, $id))->toBe('anna@example.com');

    $accounts->enrol(Audience::Trainee, $id, TwoFactorMethod::App, 'JBSWY3DPEHPK3PXP', $at, [$codes]);

    $state = $accounts->state(Audience::Trainee, $id);

    expect($state)->not->toBeNull()
        ->and($state?->method)->toBe(TwoFactorMethod::App)
        // The column is encrypted and the cast is what opens it: a secret on the row is
        // worth every session in the instance.
        ->and($state?->secret)->toBe('JBSWY3DPEHPK3PXP')
        ->and($state?->recoveryCodes)->toBe([['hash' => $codes, 'used' => false]]);

    $stored = (string) DB::connection('trainee')->table('trainees')->value('two_factor_secret');

    expect($stored)->not->toBe('JBSWY3DPEHPK3PXP');

    $accounts->clear(Audience::Trainee, $id);

    expect($accounts->state(Audience::Trainee, $id))->toBeNull();
});

it('spends a recovery code on the row and leaves the other nine alone', function (): void {
    $accounts = app(TwoFactorAccounts::class);
    $id = secondFactorAccount();
    $at = new DateTimeImmutable('2026-01-01 09:00:00', new DateTimeZone('UTC'));

    $first = RecoveryCodes::hash('ABCDE-FGHJK');
    $second = RecoveryCodes::hash('KLMNP-QRSTV');

    $accounts->enrol(Audience::Trainee, $id, TwoFactorMethod::App, 'JBSWY3DPEHPK3PXP', $at, [$first, $second]);
    $accounts->spendRecoveryCode(Audience::Trainee, $id, $first);

    $state = $accounts->state(Audience::Trainee, $id);

    expect($state?->accepts($first))->toBeFalse()
        ->and($state?->hasSpent($first))->toBeTrue()
        ->and($state?->accepts($second))->toBeTrue()
        ->and($state?->method)->toBe(TwoFactorMethod::App);
});

it('keeps an account on the shared connection separate from a trainee', function (): void {
    $accounts = app(TwoFactorAccounts::class);
    $admin = anAdmin('beheer@example.com');
    $trainee = secondFactorAccount();
    $at = new DateTimeImmutable('2026-01-01 09:00:00', new DateTimeZone('UTC'));

    $accounts->enrol(Audience::Admin, (string) $admin->id, TwoFactorMethod::Email, null, $at, []);

    expect($accounts->state(Audience::Admin, (string) $admin->id)?->method)->toBe(TwoFactorMethod::Email)
        ->and($accounts->state(Audience::Trainee, $trainee))->toBeNull();
});

it('answers a mailed code once, then counts the guesses and stops', function (): void {
    $codes = app(EmailCodes::class);
    $id = secondFactorAccount();
    $at = new DateTimeImmutable('2026-01-01 09:00:00', new DateTimeZone('UTC'));

    expect($codes->issue(Audience::Trainee, $id, '123456', $at))->toBeTrue();

    for ($attempt = 1; $attempt < EmailCodes::MAX_ATTEMPTS; $attempt++) {
        expect($codes->verify(Audience::Trainee, $id, '000000', $at)->reason())->toBe('wrong_code');
    }

    $codes->verify(Audience::Trainee, $id, '000000', $at);

    // The last wrong guess spends the entry, and the right code is not a way back in:
    // otherwise MAX_ATTEMPTS would be a speed bump.
    expect($codes->verify(Audience::Trainee, $id, '123456', $at)->accepted())->toBeFalse()
        ->and($codes->verify(Audience::Trainee, $id, '123456', $at)->reason())->toBe('too_many_attempts');
});

it('expires a mailed code, and forgets it once it is used', function (): void {
    $codes = app(EmailCodes::class);
    $id = secondFactorAccount();
    $at = new DateTimeImmutable('2026-01-01 09:00:00', new DateTimeZone('UTC'));

    $codes->issue(Audience::Trainee, $id, '123456', $at);

    expect($codes->verify(Audience::Trainee, $id, '123456', $at->modify('+'.(EmailCodes::TTL_MINUTES + 1).' minutes')))
        ->toBe(EmailCodeResult::Expired);

    $codes->issue(Audience::Trainee, $id, '654321', $at);

    expect($codes->verify(Audience::Trainee, $id, '654321', $at)->accepted())->toBeTrue()
        ->and($codes->verify(Audience::Trainee, $id, '654321', $at))->toBe(EmailCodeResult::Missing);
});

it('refuses to mail more than three codes inside the window', function (): void {
    $codes = app(EmailCodes::class);
    $id = secondFactorAccount();
    $at = new DateTimeImmutable('2026-01-01 09:00:00', new DateTimeZone('UTC'));

    for ($send = 1; $send <= EmailCodes::MAX_SENDS; $send++) {
        expect($codes->issue(Audience::Trainee, $id, '12345'.$send, $at->modify('+'.$send.' seconds')))->toBeTrue();
    }

    expect($codes->issue(Audience::Trainee, $id, '999999', $at->modify('+30 seconds')))->toBeFalse()
        // And the window slides: fifteen minutes after the first send there is room again.
        ->and($codes->issue(Audience::Trainee, $id, '999999', $at->modify('+'.(EmailCodes::SEND_WINDOW_MINUTES + 1).' minutes')))->toBeTrue();
});

it('tracks a half-finished sign-in, its attempts and its own end', function (): void {
    $pending = app(PendingTwoFactor::class);
    $id = secondFactorAccount();
    $at = new DateTimeImmutable('2026-01-01 09:00:00', new DateTimeZone('UTC'));

    $state = $pending->start(Audience::Trainee, $id, $at);

    expect($state->failedAttempts())->toBe(0)
        ->and($pending->find(Audience::Trainee, $id)?->failedAttempts())->toBe(0);

    $pending->save($state->withAttempt($at));

    expect($pending->find(Audience::Trainee, $id)?->failedAttempts())->toBe(1);

    // Past its lifetime the claim is worth nothing: a session kept open overnight is not
    // a sign-in waiting to happen.
    $this->travel(PendingTwoFactor::LIFETIME_MINUTES + 1)->minutes();

    expect($pending->find(Audience::Trainee, $id))->toBeNull();

    $this->travelBack();

    $pending->end(Audience::Trainee, $id);

    expect($pending->find(Audience::Trainee, $id))->toBeNull();
});

it('holds the half-finished enrolment, and drops it when it is done', function (): void {
    $enrolment = app(PendingEnrolment::class);
    $id = secondFactorAccount();
    $at = new DateTimeImmutable('2026-01-01 09:00:00', new DateTimeZone('UTC'));

    $enrolment->remember(Audience::Trainee, $id, TwoFactorMethod::App, 'JBSWY3DPEHPK3PXP', $at);

    expect($enrolment->find(Audience::Trainee, $id)?->secret)->toBe('JBSWY3DPEHPK3PXP');

    $enrolment->forget(Audience::Trainee, $id);

    expect($enrolment->find(Audience::Trainee, $id))->toBeNull();
});

it('claims a TOTP step once, and lets the next step through', function (): void {
    $guard = app(TotpStepGuard::class);
    $id = secondFactorAccount();
    $at = new DateTimeImmutable('2026-01-01 09:00:00', new DateTimeZone('UTC'));
    $step = intdiv($at->getTimestamp(), TotpVerifier::STEP_SECONDS);

    expect($guard->claim(Audience::Trainee, $id, $step, $at))->toBeTrue()
        ->and($guard->claim(Audience::Trainee, $id, $step, $at->modify('+5 seconds')))->toBeFalse()
        ->and($guard->claim(Audience::Trainee, $id, $step + 1, $at->modify('+'.TotpVerifier::STEP_SECONDS.' seconds')))->toBeTrue();
});
