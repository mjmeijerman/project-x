<?php

declare(strict_types=1);

namespace Vakproef\Certification\Domain;

/**
 * Hands out a reference no certificate in this instance carries yet.
 *
 * A port, not a factory in the aggregate: uniqueness is a property of the store - the
 * unique index on certificates.number - and the draw is a property of the operating
 * system's CSPRNG. What is left for the aggregate is the format, and that is the value
 * object's own rule.
 *
 * This replaces the gapless per-year sequence and its row lock. There is no counter and
 * no SELECT ... FOR UPDATE any more: a collision is astronomically unlikely (~39 bits)
 * and is retried, bounded, against the index that refuses it.
 */
interface CertificateReferences
{
    public function next(\DateTimeImmutable $issuedAt): CertificateReference;
}
