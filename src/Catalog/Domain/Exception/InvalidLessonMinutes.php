<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

final class InvalidLessonMinutes extends \RuntimeException implements DomainRuleViolation
{
    public static function because(int $minutes): self
    {
        return new self(sprintf('A lesson takes between 1 and 600 minutes; %d is not a duration.', $minutes));
    }

    public function errorCode(): string
    {
        return 'invalid_lesson_minutes';
    }
}
