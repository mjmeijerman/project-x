<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

final class CourseAlreadyArchived extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $courseId): self
    {
        return new self(sprintf('Course %s is already archived.', $courseId->toString()));
    }

    public function errorCode(): string
    {
        return 'course_already_archived';
    }
}
