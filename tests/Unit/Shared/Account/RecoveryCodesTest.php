<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Account\RecoveryCodes;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Account\TwoFactorState;

/*
 * The ten codes a person keeps on paper.
 *
 * Two things have to hold and neither is visible in the shape of the code: a code is
 * spent once and never again, and the hash is of the normalised code, so the dash and
 * the casing a person types do not decide whether they get back in.
 */

it('mints ten codes, ten characters and a dash, from an alphabet without look-alikes', function (): void {
    $codes = (new RecoveryCodes)->mint();

    expect($codes)->toHaveCount(RecoveryCodes::COUNT)
        ->and(array_unique($codes))->toHaveCount(RecoveryCodes::COUNT);

    foreach ($codes as $code) {
        expect($code)->toMatch('/^[2-9A-HJ-NP-Z]{5}-[2-9A-HJ-NP-Z]{5}$/')
            ->and($code)->not->toContain('0')
            ->and($code)->not->toContain('1')
            ->and($code)->not->toContain('O')
            ->and($code)->not->toContain('I');
    }
});

it('hashes the normalised code, so the dash and the casing are presentation', function (): void {
    $hash = RecoveryCodes::hash('ABCDE-FGHJK');

    expect($hash)->toBe(hash('sha256', 'ABCDEFGHJK'))
        ->and(RecoveryCodes::hash('abcde fghjk'))->toBe($hash)
        ->and(RecoveryCodes::hash('ABCDEFGHJK'))->toBe($hash)
        ->and(RecoveryCodes::hash('ABCDE-FGHJL'))->not->toBe($hash);
});

it('accepts an unspent code once, and remembers that it is spent', function (): void {
    $hash = RecoveryCodes::hash('ABCDE-FGHJK');

    $state = TwoFactorState::enrolled(TwoFactorMethod::App, 'SECRET', new DateTimeImmutable('2026-01-01 09:00:00'), [
        ['hash' => $hash, 'used' => false],
        ['hash' => RecoveryCodes::hash('KLMNP-QRSTV'), 'used' => false],
    ]);

    expect($state->accepts($hash))->toBeTrue()
        ->and($state->hasSpent($hash))->toBeFalse()
        ->and($state->unusedRecoveryCodes())->toHaveCount(2);

    $spent = $state->withSpentCode($hash);

    expect($spent->accepts($hash))->toBeFalse()
        ->and($spent->hasSpent($hash))->toBeTrue()
        ->and($spent->unusedRecoveryCodes())->toHaveCount(1)
        // The other nine are untouched: spending one code is not spending the list.
        ->and($spent->accepts(RecoveryCodes::hash('KLMNP-QRSTV')))->toBeTrue();
});

it('does not accept a code whose hash nobody holds', function (): void {
    $state = TwoFactorState::enrolled(TwoFactorMethod::Email, null, new DateTimeImmutable('2026-01-01 09:00:00'), [
        ['hash' => RecoveryCodes::hash('ABCDE-FGHJK'), 'used' => false],
    ]);

    expect($state->accepts(RecoveryCodes::hash('KLMNP-QRSTV')))->toBeFalse()
        ->and($state->hasSpent(RecoveryCodes::hash('KLMNP-QRSTV')))->toBeFalse();
});

it('says which method wants a mail, and which one has a secret to show', function (): void {
    $at = new DateTimeImmutable('2026-01-01 09:00:00');

    expect(TwoFactorState::enrolled(TwoFactorMethod::Email, null, $at, [])->usesEmail())->toBeTrue()
        ->and(TwoFactorState::enrolled(TwoFactorMethod::Email, null, $at, [])->hasTOTPSecret())->toBeFalse()
        ->and(TwoFactorState::enrolled(TwoFactorMethod::App, 'SECRET', $at, [])->usesEmail())->toBeFalse()
        ->and(TwoFactorState::enrolled(TwoFactorMethod::App, 'SECRET', $at, [])->hasTOTPSecret())->toBeTrue();
});
