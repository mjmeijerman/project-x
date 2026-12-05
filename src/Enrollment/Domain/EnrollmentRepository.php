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

    /**
     * Whether this learner already follows this course right now.
     *
     * The question the enrol command asks before it writes anything (PW-01). It is one
     * query on purpose: the answer is a fact about the pair, not about one aggregate, and
     * the row that holds it is the row a second enrollment would collide with.
     */
    public function hasActive(Id $learnerId, Id $courseId): bool;

    public function save(Enrollment $enrollment): void;
}
