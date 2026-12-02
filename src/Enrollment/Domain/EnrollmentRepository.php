<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain;

use Vakproef\Shared\Domain\Id;

/**
 * Stores and restores the enrollment aggregate, next to the aggregate it stores.
 */
interface EnrollmentRepository
{
    public function get(Id $enrollmentId): ?Enrollment;

    public function save(Enrollment $enrollment): void;
}
