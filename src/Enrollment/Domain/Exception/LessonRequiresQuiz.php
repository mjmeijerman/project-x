<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Exception;

use RuntimeException;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

/**
 * A lesson with questions is finished by answering them. The button that marks a lesson
 * done without one stays where it was, for the lessons that have no questions.
 */
final class LessonRequiresQuiz extends RuntimeException implements DomainRuleViolation
{
    public static function for(Id $enrollmentId, Id $lessonId): self
    {
        return new self(sprintf(
            'Lesson %s of enrollment %s has a quiz; completing it means answering the quiz.',
            $lessonId->toString(),
            $enrollmentId->toString(),
        ));
    }

    public function errorCode(): string
    {
        return 'lesson_requires_quiz';
    }
}
