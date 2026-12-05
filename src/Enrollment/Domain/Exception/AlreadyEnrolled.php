<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

/**
 * One learner, one course, one seat (PW-01).
 *
 * The learner's own list is a list, and a second enrollment in the same course showed
 * the course twice: every call to POST /enrollments appended a row and fired the events
 * that follow it. The rule is stated here and again as a unique index, because a rule
 * alone loses to two requests in flight and an index alone answers a caller with a 500.
 *
 * The code is the one the invitation path already shows for the same situation, so the
 * panel and the API cannot drift into two sentences for one fact.
 */
final class AlreadyEnrolled extends \RuntimeException implements DomainRuleViolation
{
    public static function for(Id $learnerId, Id $courseId): self
    {
        return new self(sprintf(
            'Learner %s is already enrolled in course %s.',
            $learnerId->toString(),
            $courseId->toString(),
        ));
    }

    public function errorCode(): string
    {
        return 'trainee_already_in_course';
    }
}
