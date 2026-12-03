<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Fact event: the learner withdrew from the course, and the seat is free again.
 *
 * Not a delete and not a hidden row: the enrollment still says who followed which course
 * and how far they got, and the certificate keeps its own snapshot. What changes is
 * access - the next request for that course is a 404, and the course is off the list.
 */
final readonly class EnrollmentWithdrawn implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $enrollmentId,
        private Id $learnerId,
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
        return 'enrollment.withdrawn';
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
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'enrollment_id' => $this->enrollmentId->toString(),
            'learner_id' => $this->learnerId->toString(),
            'course_id' => $this->courseId->toString(),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
