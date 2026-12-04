<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure\Persistence;

use Vakproef\Certification\Domain\CertificateReferenceBytes;

/**
 * The reference's characters, from the operating system's CSPRNG.
 *
 * One call, and it is random_bytes: a counter, a timestamp or a hash of either - in
 * sequence, in a stored id, in the issue date - is exactly the hole the sequential
 * number had, in a different font. A test reads this file and refuses a swap.
 */
final readonly class RandomCertificateReferenceBytes implements CertificateReferenceBytes
{
    public function byte(): int
    {
        return ord(random_bytes(1));
    }
}
