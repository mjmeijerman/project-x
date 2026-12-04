<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure\Persistence;

use Vakproef\Certification\Domain\CertificateReference;
use Vakproef\Certification\Domain\CertificateReferenceBytes;
use Vakproef\Certification\Domain\CertificateReferences;

/**
 * Draws a reference and checks the store has never handed it out.
 *
 * No row lock and no sequence table: the uniqueness that used to need SELECT ... FOR
 * UPDATE comes from drawing such a wide value that a clash is a curiosity, and from the
 * unique index on certificates.number refusing the one that does clash. The retry here is
 * bounded; a clash the index refuses after these attempts lands as an exception, which
 * the relay treats the way it treats every other failed step - at-least-once, so the
 * certificate is issued on the next pass instead of twice.
 */
final readonly class GeneratedCertificateReferences implements CertificateReferences
{
    private const MAX_ATTEMPTS = 5;

    public function __construct(private CertificateReferenceBytes $bytes) {}

    public function next(\DateTimeImmutable $issuedAt): CertificateReference
    {
        $year = (int) $issuedAt->format('Y');

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $reference = CertificateReference::generate($year, $this->bytes);

            if (! CertificateRecord::query()->where('number', $reference->toString())->exists()) {
                return $reference;
            }
        }

        throw new \RuntimeException(sprintf(
            'Could not draw a certificate reference for %d that no certificate carries, after %d attempts.',
            $year,
            self::MAX_ATTEMPTS,
        ));
    }
}
