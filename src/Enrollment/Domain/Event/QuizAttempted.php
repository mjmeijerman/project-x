<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Fact event: an attempt was recorded, with the score it earned.
 *
 * `passed` is the comparison against the course's own pass mark, decided in this context
 * from the question set it projected: an admin watching a trainee and a trainee reading
 * their own page read the same number.
 */
final readonly class QuizAttempted implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $enrollmentId,
        private string $ownerType,
        private Id $ownerId,
        private int $scoreBasisPoints,
        private bool $passed,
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
        return 'enrollment.quiz_attempted';
    }

    public function enrollmentId(): Id
    {
        return $this->enrollmentId;
    }

    public function ownerType(): string
    {
        return $this->ownerType;
    }

    public function ownerId(): Id
    {
        return $this->ownerId;
    }

    public function scoreBasisPoints(): int
    {
        return $this->scoreBasisPoints;
    }

    public function passed(): bool
    {
        return $this->passed;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'enrollment_id' => $this->enrollmentId->toString(),
            'owner_type' => $this->ownerType,
            'owner_id' => $this->ownerId->toString(),
            'score_basis_points' => $this->scoreBasisPoints,
            'passed' => $this->passed,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
