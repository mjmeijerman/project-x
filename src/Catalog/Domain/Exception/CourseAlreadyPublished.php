<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;
use Credentia\Shared\Domain\Id;

final class CourseAlreadyPublished extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $courseId): self
    {
        return new self(sprintf('Course %s is already published.', $courseId->toString()));
    }

    public function errorCode(): string
    {
        return 'course_already_published';
    }
}
