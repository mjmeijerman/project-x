<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use RuntimeException;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

/**
 * A seat was asked for in a course nobody can enrol in yet.
 *
 * The same sentence Enrollment shows for the same rule: the error code is the shared one,
 * so an admin who invites to a draft and a learner who enrols in one read one product
 * message, in their own language, instead of a stack trace.
 */
final class CourseNotOpenForEnrollment extends RuntimeException implements DomainRuleViolation
{
    public static function for(string $courseId): self
    {
        return new self(sprintf('Course %s is not published, so no learner can be given a seat in it.', $courseId));
    }

    public function errorCode(): string
    {
        return 'course_not_published';
    }
}
