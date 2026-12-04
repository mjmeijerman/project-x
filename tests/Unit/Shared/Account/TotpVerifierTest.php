<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Account\TotpVerifier;

/*
 * The algorithm, against the numbers somebody else published.
 *
 * RFC 6238's appendix B is the only test that can catch a code that is self-consistent
 * and wrong: an authenticator app on a phone does not read our tests, so the expected
 * values are the RFC's, typed once, at the six timestamps that catch a truncation, a
 * counter, or a byte order that drifted.
 */

function verifier(): TotpVerifier
{
    return new TotpVerifier;
}

function rfcSecret(): string
{
    // The RFC's ASCII secret, in the base32 an account row actually holds.
    return 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
}

it('matches the RFC 6238 vectors for SHA-1', function (string $moment, string $expected): void {
    $at = new DateTimeImmutable($moment, new DateTimeZone('UTC'));

    expect(verifier()->codeAt(rfcSecret(), $at, 8))->toBe($expected);
})->with([
    ['@59', '94287082'],
    ['@1111111109', '07081804'],
    ['@1111111111', '14050471'],
    ['@1234567890', '89005924'],
    ['@2000000000', '69279037'],
    ['@20000000000', '65353130'],
]);

it('gives six digits by default, and the same step every time inside it', function (): void {
    $at = new DateTimeImmutable('@1111111109', new DateTimeZone('UTC'));

    $code = verifier()->codeAt(rfcSecret(), $at);

    // 1111111109 is the last second of its step (1111111109 % 30 = 29), so the second
    // before it is the same code and the second after it is the next one.
    expect($code)->toHaveLength(6)
        ->and(verifier()->codeAt(rfcSecret(), $at->modify('-1 second')))->toBe($code)
        ->and(verifier()->codeAt(rfcSecret(), $at->modify('+1 second')))->not->toBe($code);
});

it('accepts the code of the step before and after, and nothing further', function (): void {
    $at = new DateTimeImmutable('@1234567890', new DateTimeZone('UTC'));

    $previous = verifier()->codeAt(rfcSecret(), $at->modify('-30 seconds'));
    $next = verifier()->codeAt(rfcSecret(), $at->modify('+30 seconds'));
    $far = verifier()->codeAt(rfcSecret(), $at->modify('+90 seconds'));

    expect(verifier()->matchedStep(rfcSecret(), $previous, $at))->toBeInt()
        ->and(verifier()->matchedStep(rfcSecret(), $next, $at))->toBeInt()
        ->and(verifier()->matchedStep(rfcSecret(), $far, $at))->toBeNull();
});

it('reads codes with the spaces a person copies from the page', function (): void {
    $at = new DateTimeImmutable('@1234567890', new DateTimeZone('UTC'));
    $code = verifier()->codeAt(rfcSecret(), $at);

    $spaced = substr($code, 0, 3).' '.substr($code, 3);

    expect(verifier()->matchedStep(rfcSecret(), $spaced, $at))->toBeInt();
});

it('mints a secret of twenty bytes, in base32, and writes a usable provisioning uri', function (): void {
    $secret = verifier()->generateSecret();

    expect(strlen($secret))->toBe(32)
        ->and($secret)->toMatch('/^[A-Z2-7]{32}$/')
        ->and(verifier()->codeAt($secret, new DateTimeImmutable('now', new DateTimeZone('UTC'))))
        ->toHaveLength(6);

    $uri = verifier()->provisioningUri($secret, 'anna@example.com', 'Vakproef');

    expect($uri)->toStartWith('otpauth://totp/')
        ->and($uri)->toContain('secret='.$secret)
        ->and($uri)->toContain('issuer=Vakproef')
        ->and($uri)->toContain('digits=6')
        ->and($uri)->toContain('period=30');
});

it('derives the demo key from the address, so the seeder needs no list of secrets', function (): void {
    $first = TotpVerifier::secretFromSeed('vakproef-demo:anna@example.com');
    $again = TotpVerifier::secretFromSeed('vakproef-demo:anna@example.com');
    $other = TotpVerifier::secretFromSeed('vakproef-demo:bram@example.com');

    expect($first)->toBe($again)
        ->and($first)->not->toBe($other)
        ->and($first)->toHaveLength(32);
});

it('groups a secret in fours for a person reading it off the page', function (): void {
    expect(TotpVerifier::groupSecret('ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'))
        ->toBe('ABCD EFGH IJKL MNOP QRST UVWX YZ23 4567');
});

it('refuses a code that is not six digits, before it matches anything', function (): void {
    $at = new DateTimeImmutable('@59', new DateTimeZone('UTC'));

    // An empty field, a half-typed code and eight digits all leave no step to claim: the
    // alternative is a code of the right shape being found inside a longer string.
    expect(verifier()->matchedStep(rfcSecret(), '', $at))->toBeNull()
        ->and(verifier()->matchedStep(rfcSecret(), '12345', $at))->toBeNull()
        ->and(verifier()->matchedStep(rfcSecret(), '287082 8', $at))->toBeNull();
});

it('decodes a secret that was read back in the fours it was shown in, and refuses a stray character', function (): void {
    $grouped = TotpVerifier::groupSecret(rfcSecret());
    $at = new DateTimeImmutable('@59', new DateTimeZone('UTC'));

    expect(verifier()->codeAt($grouped, $at, 8))->toBe('94287082');
});

it('refuses a secret with a character base32 does not have', function (): void {
    // 0, 1, 8 and 9 look like base32 and are not: stripping them would silently make a
    // different key, so a secret that carries one is an error, not a typo to guess past.
    expect(fn () => verifier()->codeAt('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJ0', new DateTimeImmutable('@59')))
        ->toThrow(InvalidArgumentException::class, 'That is not a base32 secret.');
});
