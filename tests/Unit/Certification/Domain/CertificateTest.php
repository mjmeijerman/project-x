<?php

declare(strict_types=1);

use Vakproef\Certification\Domain\Certificate;
use Vakproef\Certification\Domain\CertificateReference;
use Vakproef\Certification\Domain\Event\CertificateIssued;
use Vakproef\Certification\Domain\Event\CertificateRevoked;
use Vakproef\Certification\Domain\Exception\CertificateAlreadyRevoked;
use Vakproef\Certification\Domain\Exception\CertificateIssuedBeforeCompletion;
use Vakproef\Certification\Domain\Exception\InvalidCertificateHolder;
use Vakproef\Certification\Domain\Exception\InvalidRevocationReason;

/*
 * The certificate's rules, with no framework and no database: when it may exist, what
 * it may say, and the one thing that may happen to it afterwards.
 */

function aCertificate(
    ?string $learnerName = 'Anna de Vries',
    ?DateTimeImmutable $issuedAt = null,
    ?DateTimeImmutable $completedAt = null,
): Certificate {
    return Certificate::issue(
        uuid(500),
        CertificateReference::fromString('CERT-2026-7F6K-9QX2'),
        uuid(2),
        $learnerName ?? '',
        uuid(3),
        'Basic life support',
        $issuedAt ?? at('2026-02-01 10:00:00'),
        $completedAt ?? at('2026-02-01 09:00:00'),
    );
}

it('issues a certificate and records the fact', function (): void {
    $certificate = aCertificate();

    $events = $certificate->pullEvents();
    $issued = $events[0];

    assert($issued instanceof CertificateIssued);

    expect($certificate->reference()->toString())->toBe('CERT-2026-7F6K-9QX2')
        ->and($certificate->learnerId()->equals(uuid(2)))->toBeTrue()
        ->and($certificate->learnerName())->toBe('Anna de Vries')
        ->and($certificate->courseId()->equals(uuid(3)))->toBeTrue()
        ->and($certificate->courseTitle())->toBe('Basic life support')
        ->and($certificate->issuedAt())->toEqual(at('2026-02-01 10:00:00'))
        ->and($certificate->canBeRevoked())->toBeTrue()
        ->and($certificate->isRevoked())->toBeFalse()
        ->and($certificate->revokedAt())->toBeNull()
        ->and($certificate->revokeReason())->toBeNull()
        ->and($events)->toHaveCount(1)
        ->and($issued->number())->toBe('CERT-2026-7F6K-9QX2')
        // Pulling drains: a second pull must not hand the same fact to the outbox twice.
        ->and($certificate->pullEvents())->toBe([]);
});

it('refuses a certificate without a holder', function (): void {
    expect(fn (): Certificate => aCertificate(learnerName: '   '))
        ->toThrow(InvalidCertificateHolder::class);
});

it('refuses a holder name that would break the page', function (): void {
    expect(fn (): Certificate => aCertificate(learnerName: str_repeat('a', 121)))
        ->toThrow(InvalidCertificateHolder::class);
});

it('refuses to be issued before the enrollment finished', function (): void {
    expect(fn (): Certificate => aCertificate(
        issuedAt: at('2026-02-01 08:00:00'),
        completedAt: at('2026-02-01 09:00:00'),
    ))->toThrow(CertificateIssuedBeforeCompletion::class);
});

it('keeps an unknown course title as nothing instead of an empty line', function (): void {
    $certificate = Certificate::issue(
        uuid(500),
        CertificateReference::fromString('CERT-2026-7F6K-9QX2'),
        uuid(2),
        'Anna de Vries',
        uuid(3),
        '   ',
        at('2026-02-01 10:00:00'),
        at('2026-02-01 09:00:00'),
    );
    $withoutTitle = Certificate::issue(
        uuid(501),
        CertificateReference::fromString('CERT-2026-2P4N-8VJC'),
        uuid(2),
        'Anna de Vries',
        uuid(4),
        null,
        at('2026-02-01 10:00:00'),
        at('2026-02-01 09:00:00'),
    );

    expect($certificate->courseTitle())->toBeNull()
        ->and($withoutTitle->courseTitle())->toBeNull();
});

it('revokes once, keeps the row, and records the fact', function (): void {
    $certificate = aCertificate();
    $certificate->pullEvents();

    $certificate->revoke(at('2026-03-01 12:00:00'), ' Verkeerde deelnemer ');

    $events = $certificate->pullEvents();
    $revoked = $events[0];

    assert($revoked instanceof CertificateRevoked);

    expect($certificate->isRevoked())->toBeTrue()
        ->and($certificate->canBeRevoked())->toBeFalse()
        ->and($certificate->revokedAt())->toEqual(at('2026-03-01 12:00:00'))
        ->and($certificate->revokeReason())->toBe('Verkeerde deelnemer')
        // Revoking keeps the reference: the copy an employer holds must keep resolving.
        ->and($certificate->reference()->toString())->toBe('CERT-2026-7F6K-9QX2')
        ->and($events)->toHaveCount(1)
        ->and($revoked->number())->toBe('CERT-2026-7F6K-9QX2')
        ->and($revoked->reason())->toBe('Verkeerde deelnemer');
});

it('refuses a second revocation', function (): void {
    $certificate = aCertificate();
    $certificate->revoke(at('2026-03-01 12:00:00'), 'Verkeerde deelnemer');

    expect(fn () => $certificate->revoke(at('2026-03-02 12:00:00'), 'Nog een keer'))
        ->toThrow(CertificateAlreadyRevoked::class);
});

it('refuses a revocation without a reason', function (): void {
    expect(fn () => aCertificate()->revoke(at('2026-03-01 12:00:00'), '  '))
        ->toThrow(InvalidRevocationReason::class);
});

it('refuses a reason nobody could read on a page', function (): void {
    expect(fn () => aCertificate()->revoke(at('2026-03-01 12:00:00'), str_repeat('a', 256)))
        ->toThrow(InvalidRevocationReason::class);
});

it('restores a revoked certificate without recording anything', function (): void {
    $certificate = Certificate::reconstitute(
        uuid(500),
        CertificateReference::fromString('CERT-2026-7F6K-9QX2'),
        uuid(2),
        'Anna de Vries',
        uuid(3),
        null,
        at('2026-02-01 10:00:00'),
        at('2026-03-01 12:00:00'),
        'Verkeerde deelnemer',
    );

    expect($certificate->id()->equals(uuid(500)))->toBeTrue()
        ->and($certificate->isRevoked())->toBeTrue()
        ->and($certificate->revokeReason())->toBe('Verkeerde deelnemer')
        ->and($certificate->pullEvents())->toBe([]);
});
