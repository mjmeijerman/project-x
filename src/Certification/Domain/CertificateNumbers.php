<?php

declare(strict_types=1);

namespace Credentia\Certification\Domain;

/**
 * Allocates the next number of the year, inside the transaction that writes the
 * certificate.
 *
 * A port, not a uuid factory: the number has to be readable, gapless per year and
 * unique per instance, and all three are properties of the store, not of the domain.
 */
interface CertificateNumbers
{
    public function next(\DateTimeImmutable $issuedAt): CertificateNumber;
}
