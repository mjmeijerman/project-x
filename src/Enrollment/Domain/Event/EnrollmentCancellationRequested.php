<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent: someone with the rights took a learner off a course.
 *
 * Revoking access is a write, so it goes through the same door as every other write:
 * one intent, one command, one aggregate change. The effect is deliberately blunt -
 * the enrollment is cancelled, and the learner's course page is a 404 on the next
 * request, because the enrollment they were looking at no longer counts.
 */
final readonly class EnrollmentCancellationRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $enrollmentId,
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
        return 'enrollment.enrollment_cancellation_requested';
    }

    public function enrollmentId(): Id
    {
        return $this->enrollmentId;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'enrollment_id' => $this->enrollmentId->toString(),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
