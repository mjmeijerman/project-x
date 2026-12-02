<?php

declare(strict_types=1);

use Credentia\Certification\Domain\CertificateNumber;
use Credentia\Certification\Domain\Exception\InvalidCertificateNumber;

/*
 * The number is the interface: someone reads it off a certificate and types it into a
 * browser, so the format is pinned here and enforced everywhere else.
 */

it('prints a number a person can read over the telephone', function (): void {
    $number = CertificateNumber::forSequence(2026, 123);

    expect($number->toString())->toBe('CERT-2026-000123')
        ->and((string) $number)->toBe('CERT-2026-000123')
        ->and($number->equals(CertificateNumber::fromString('CERT-2026-000123')))->toBeTrue()
        ->and($number->equals(CertificateNumber::forSequence(2026, 124)))->toBeFalse();
});

it('accepts a number of the documented form', function (): void {
    expect(CertificateNumber::fromString('CERT-2026-000001')->toString())->toBe('CERT-2026-000001');
});

it('refuses anything that is not one of our numbers', function (string $value): void {
    expect(fn (): CertificateNumber => CertificateNumber::fromString($value))
        ->toThrow(InvalidCertificateNumber::class);
})->with([
    'a uuid' => '00000000-0000-4000-8000-000000000001',
    'a typo in the prefix' => 'CERT2026-000123',
    'a short sequence' => 'CERT-2026-123',
    'lowercase' => 'cert-2026-000123',
    'trailing space' => 'CERT-2026-000123 ',
]);

it('refuses a year or a sequence that cannot be printed', function (): void {
    expect(fn (): CertificateNumber => CertificateNumber::forSequence(1000, 1))
        ->toThrow(InvalidCertificateNumber::class)
        ->and(fn (): CertificateNumber => CertificateNumber::forSequence(2026, 0))
        ->toThrow(InvalidCertificateNumber::class)
        ->and(fn (): CertificateNumber => CertificateNumber::forSequence(2026, 1_000_000))
        ->toThrow(InvalidCertificateNumber::class);
});
