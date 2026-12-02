<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;
use Credentia\Shared\Domain\Id;

final class CourseCannotBePublishedWithoutLessons extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $courseId): self
    {
        return new self(sprintf('Course %s has no lessons, so there is nothing to publish.', $courseId->toString()));
    }

    public function errorCode(): string
    {
        return 'course_has_no_lessons';
    }
}
