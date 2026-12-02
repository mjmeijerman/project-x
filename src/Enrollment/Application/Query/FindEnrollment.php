<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Application\Query;

use Credentia\Shared\Domain\Id;

/**
 * Reads are queries: a controller calls this directly, with no event in between.
 */
interface FindEnrollment
{
    public function find(Id $enrollmentId): ?EnrollmentView;
}
