<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;
use Credentia\Shared\Domain\Id;

final class LessonAlreadyCompleted extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $enrollmentId, Id $lessonId): self
    {
        return new self(sprintf('Lesson %s was already completed in enrollment %s.', $lessonId->toString(), $enrollmentId->toString()));
    }

    public function errorCode(): string
    {
        return 'lesson_already_completed';
    }
}
