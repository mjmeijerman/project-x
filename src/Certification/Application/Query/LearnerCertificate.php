<?php

declare(strict_types=1);

namespace Vakproef\Certification\Application\Query;

/**
 * One row of "my certificates": the number the public check page takes, the course as
 * it was issued, and whether it still stands.
 */
final readonly class LearnerCertificate
{
    public function __construct(
        public string $number,
        public ?string $courseTitle,
        public string $issuedAt,
        public ?string $revokedAt,
    ) {}

    public function isRevoked(): bool
    {
        return $this->revokedAt !== null;
    }
}
