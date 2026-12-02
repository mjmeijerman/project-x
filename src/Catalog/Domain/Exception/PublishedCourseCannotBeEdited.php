<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;
use Credentia\Shared\Domain\Id;

/**
 * A published course may be extended, renamed or archived - never cut back.
 * Enrollments already point at its lessons.
 */
final class PublishedCourseCannotBeEdited extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $courseId): self
    {
        return new self(sprintf('Course %s is published: it can be extended, renamed or archived, not cut back.', $courseId->toString()));
    }

    public function errorCode(): string
    {
        return 'published_course_cannot_be_edited';
    }
}
