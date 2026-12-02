<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

use Vakproef\Shared\Domain\Id;

/**
 * Reads are queries: a controller calls this directly, with no event in between.
 */
interface FindEnrollment
{
    public function find(Id $enrollmentId): ?EnrollmentView;
}
