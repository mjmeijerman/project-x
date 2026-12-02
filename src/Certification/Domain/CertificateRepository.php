<?php

declare(strict_types=1);

namespace Credentia\Certification\Domain;

use Credentia\Shared\Domain\Id;

/**
 * Stores and restores the certificate aggregate, next to the aggregate it stores.
 */
interface CertificateRepository
{
    public function get(Id $certificateId): ?Certificate;

    public function byNumber(CertificateNumber $number): ?Certificate;

    /**
     * The certificate a learner already holds for a course, if any: one certificate per
     * learner per course, whatever caused the second attempt.
     */
    public function issuedTo(Id $learnerId, Id $courseId): ?Certificate;

    public function save(Certificate $certificate): void;
}
