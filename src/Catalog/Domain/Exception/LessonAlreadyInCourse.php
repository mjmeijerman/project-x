<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

final class LessonAlreadyInCourse extends \RuntimeException implements DomainRuleViolation
{
    public static function withId(Id $lessonId): self
    {
        return new self(sprintf('Lesson %s is already part of this course.', $lessonId->toString()));
    }

    public function errorCode(): string
    {
        return 'lesson_already_in_course';
    }
}
