<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Exception;

use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Exception\RefusalDetails;

/**
 * A trainee who still holds a seat cannot be removed.
 *
 * Withdrawing the seat is its own action - it cancels an enrollment, writes the facts
 * Enrollment owns and tells the course - so removing the account does not do it quietly
 * behind an admin's back. The sentence names the course, because "there is something in
 * the way" is not something an admin can act on.
 */
final class TraineeHasActiveEnrolment extends \RuntimeException implements DomainRuleViolation, RefusalDetails
{
    private string $course = '';

    public static function forCourse(string $courseName): self
    {
        $refusal = new self(sprintf('This trainee still holds a seat in %s.', $courseName));
        $refusal->course = $courseName;

        return $refusal;
    }

    public function errorCode(): string
    {
        return 'trainee_has_active_enrolment';
    }

    /**
     * @return array<string, string>
     */
    public function details(): array
    {
        return $this->course === '' ? [] : ['course' => $this->course];
    }
}
