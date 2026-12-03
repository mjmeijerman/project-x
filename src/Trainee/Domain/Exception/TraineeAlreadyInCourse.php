<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

/**
 * This address already holds a seat in this course.
 *
 * A second invitation would be a second enrollment for the same person and the same
 * course, which is the one thing an admin clicking twice must not produce. The panel
 * says so in a sentence, and no mail goes out.
 */
final class TraineeAlreadyInCourse extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $courseId): self
    {
        return new self(sprintf('This trainee already holds a seat in course %s.', $courseId->toString()));
    }

    public function errorCode(): string
    {
        return 'trainee_already_in_course';
    }
}
