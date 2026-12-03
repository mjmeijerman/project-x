<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent: a learner gave up their own seat on a course.
 *
 * The learner's side of the same right an admin has (PR 13): the enrollment is not the
 * learner's to keep against their will, and the request goes through the same door as
 * every other write - one intent, one command, one fact. The certificate that may
 * already exist is untouched: it was issued for work that was done.
 */
final readonly class EnrollmentWithdrawalRequested implements DomainEvent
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
        return 'enrollment.withdrawal_requested';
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
