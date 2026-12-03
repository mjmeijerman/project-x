<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Fact: a seat was handed to somebody who already had an account.
 *
 * The honest version of "uitnodigen" for a returning trainee: there is nothing to set
 * up, no link to click, no token to guess - only a course that now appears in their
 * list. It carries the same enrollment id a fresh invitation carries, so Enrollment
 * can enrol them from this event and a re-delivery enrols nobody twice.
 */
final readonly class SeatGranted implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $traineeId,
        private string $name,
        private Id $courseId,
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
        return 'trainee.seat_granted';
    }

    public function traineeId(): Id
    {
        return $this->traineeId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function courseId(): Id
    {
        return $this->courseId;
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
            'trainee_id' => $this->traineeId->toString(),
            'name' => $this->name,
            'course_id' => $this->courseId->toString(),
            'enrollment_id' => $this->enrollmentId->toString(),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
