<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Application\Command;

use Credentia\Enrollment\Domain\Prerequisite;
use Credentia\Shared\Domain\Command\Command;
use Credentia\Shared\Domain\Id;

/**
 * Dispatched by the listener on EnrollmentRequested, and by nothing else.
 */
final readonly class EnrollLearner implements Command
{
    /**
     * @param  list<Id>  $curriculum
     * @param  list<Prerequisite>  $prerequisites
     */
    public function __construct(
        public Id $enrollmentId,
        public Id $learnerId,
        public Id $courseId,
        public array $curriculum,
        public array $prerequisites,
        public \DateTimeImmutable $requestedAt,
    ) {}

    public function commandName(): string
    {
        return 'enrollment.enroll_learner';
    }
}
