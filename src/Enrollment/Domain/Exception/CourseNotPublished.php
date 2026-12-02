<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;
use Credentia\Shared\Domain\Id;

/**
 * The projection has no published course for this id: it was never published, or it
 * was archived. Enrolling is refused rather than guessed at.
 */
final class CourseNotPublished extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $courseId): self
    {
        return new self(sprintf('Course %s is not published, so a learner cannot enroll in it.', $courseId->toString()));
    }

    public function errorCode(): string
    {
        return 'course_not_published';
    }
}
