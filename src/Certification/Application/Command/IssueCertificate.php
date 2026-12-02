<?php

declare(strict_types=1);

namespace Vakproef\Certification\Application\Command;

use Vakproef\Shared\Domain\Command\Command;
use Vakproef\Shared\Domain\Id;

/**
 * Issue the certificate a finished enrollment entitles its learner to.
 *
 * The command carries the enrollment event id: that is what makes the consumer
 * idempotent, not the learner or the course.
 */
final readonly class IssueCertificate implements Command
{
    public function __construct(
        public Id $enrollmentEventId,
        public Id $learnerId,
        public string $learnerName,
        public Id $courseId,
        public \DateTimeImmutable $completedAt,
    ) {}

    public function commandName(): string
    {
        return 'certification.issue_certificate';
    }
}
