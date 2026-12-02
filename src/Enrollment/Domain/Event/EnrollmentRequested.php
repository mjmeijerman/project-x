<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain\Event;

use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Intent event: someone asked to enrol a learner. The controller dispatches it;
 * a listener turns it into the EnrollLearner command.
 *
 * It carries no curriculum: the curriculum is not the request's to state, it is
 * Catalog's, and Enrollment reads its own projection of it.
 */
final readonly class EnrollmentRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $enrollmentId,
        private Id $learnerId,
        private string $learnerName,
        private Id $courseId,
    ) {}

    public function eventId(): Id
    {
        return $this->eventId;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function eventName(): string
    {
        return 'enrollment.enrollment_requested';
    }

    public function enrollmentId(): Id
    {
        return $this->enrollmentId;
    }

    public function learnerId(): Id
    {
        return $this->learnerId;
    }

    public function learnerName(): string
    {
        return $this->learnerName;
    }

    public function courseId(): Id
    {
        return $this->courseId;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'enrollment_id' => $this->enrollmentId->toString(),
            'learner_id' => $this->learnerId->toString(),
            'learner_name' => $this->learnerName,
            'course_id' => $this->courseId->toString(),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
