<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Persistence;

use Credentia\Certification\Domain\CertificateNumber;
use Credentia\Certification\Domain\CertificateNumbers;

/**
 * Allocates the next number of the year under a row lock.
 *
 * The caller runs this inside the transaction that writes the certificate, so two
 * simultaneous completions take numbers 41 and 42 rather than both taking 41: the
 * unique index on certificates.number is the backstop, the lock is the mechanism.
 */
final readonly class SequenceCertificateNumbers implements CertificateNumbers
{
    public function next(\DateTimeImmutable $issuedAt): CertificateNumber
    {
        $year = (int) $issuedAt->format('Y');

        $sequence = CertificateSequenceRecord::query()->lockForUpdate()->find($year);

        if (! $sequence instanceof CertificateSequenceRecord) {
            CertificateSequenceRecord::query()->insertOrIgnore(['year' => $year, 'next_number' => 1]);

            $sequence = CertificateSequenceRecord::query()->lockForUpdate()->find($year);
        }

        if (! $sequence instanceof CertificateSequenceRecord) {
            throw new \RuntimeException(sprintf('Could not allocate a certificate number for %d.', $year));
        }

        $number = (int) $sequence->next_number;

        CertificateSequenceRecord::query()->where('year', $year)->update(['next_number' => $number + 1]);

        return CertificateNumber::forSequence($year, $number);
    }
}
