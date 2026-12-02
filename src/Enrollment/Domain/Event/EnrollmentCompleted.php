<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain\Event;

use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Fact event: every lesson is done. Certification reacts to this one, through the outbox.
 */
final readonly class EnrollmentCompleted implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $enrollmentId,
        private Id $learnerId,
        private Id $courseId,
        private string $learnerName,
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
        return 'enrollment.enrollment_completed';
    }

    public function enrollmentId(): Id
    {
        return $this->enrollmentId;
    }

    public function learnerId(): Id
    {
        return $this->learnerId;
    }

    public function courseId(): Id
    {
        return $this->courseId;
    }

    /**
     * The name the certificate shows. It travels with the fact because the consumer
     * may not call back into Enrollment to ask who this learner is.
     */
    public function learnerName(): string
    {
        return $this->learnerName;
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
