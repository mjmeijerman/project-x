<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;

/**
 * A course code that is not a recognisable key.
 */
final class InvalidCourseCode extends \RuntimeException implements DomainRuleViolation
{
    public static function withValue(string $value): self
    {
        return new self(sprintf('"%s" is not a course code: 2 to 32 characters from A-Z, 0-9 and "-", starting with a letter or digit.', $value));
    }

    public function errorCode(): string
    {
        return 'invalid_course_code';
    }
}
