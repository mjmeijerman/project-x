<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;

final class InvalidLessonTitle extends \RuntimeException implements DomainRuleViolation
{
    public static function becauseEmpty(): self
    {
        return new self('A lesson needs a title.');
    }

    public function errorCode(): string
    {
        return 'invalid_lesson_title';
    }
}
