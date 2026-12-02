<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;
use Credentia\Shared\Domain\Id;

final class PrerequisiteWouldBreak extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $lessonId): self
    {
        return new self(sprintf('Lesson %s cannot be removed: another lesson requires it.', $lessonId->toString()));
    }

    public function errorCode(): string
    {
        return 'prerequisite_would_break';
    }
}
