<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

final class InvalidCourseTitle extends \RuntimeException implements DomainRuleViolation
{
    public static function becauseEmpty(): self
    {
        return new self('A course needs a title.');
    }

    public function errorCode(): string
    {
        return 'invalid_course_title';
    }
}
