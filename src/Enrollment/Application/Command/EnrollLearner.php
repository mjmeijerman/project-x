<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Command;

use Vakproef\Enrollment\Domain\LearnerName;
use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Dispatched by the listener on EnrollmentRequested, and by nothing else.
 *
 * No curriculum in the command either: the handler reads it from the projection,
 * so the aggregate is built from what Catalog published, not from the request body.
 */
final readonly class EnrollLearner implements Command
{
    public function __construct(
        public Id $enrollmentId,
        public Id $learnerId,
        public LearnerName $learnerName,
        public Id $courseId,
        public \DateTimeImmutable $requestedAt,
    ) {}

    public function commandName(): string
    {
        return 'enrollment.enroll_learner';
    }
}
