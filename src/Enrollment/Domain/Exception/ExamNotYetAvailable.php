<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Exception;

use RuntimeException;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

/**
 * The exam opens when the lessons are done, not before: a passed exam is the proof that
 * the course was followed, so there has to be a course to follow first.
 */
final class ExamNotYetAvailable extends RuntimeException implements DomainRuleViolation
{
    public static function for(Id $enrollmentId, int $completed, int $total): self
    {
        return new self(sprintf(
            'Enrollment %s has %d of %d lessons done; the exam opens when all of them are.',
            $enrollmentId->toString(),
            $completed,
            $total,
        ));
    }

    public function errorCode(): string
    {
        return 'exam_not_available';
    }
}
