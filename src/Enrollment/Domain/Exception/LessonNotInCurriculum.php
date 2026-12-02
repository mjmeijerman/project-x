<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

final class LessonNotInCurriculum extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $enrollmentId, Id $lessonId): self
    {
        return new self(sprintf('Lesson %s is not part of the curriculum of enrollment %s.', $lessonId->toString(), $enrollmentId->toString()));
    }

    public function errorCode(): string
    {
        return 'lesson_not_in_curriculum';
    }
}
