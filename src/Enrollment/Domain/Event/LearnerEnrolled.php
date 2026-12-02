<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain\Event;

use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Fact event: the enrollment exists.
 */
final readonly class LearnerEnrolled implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $enrollmentId,
        private Id $learnerId,
        private string $learnerName,
        private Id $courseId,
        private int $lessonCount,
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
        return 'enrollment.learner_enrolled';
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

    public function lessonCount(): int
    {
        return $this->lessonCount;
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
            'lesson_count' => $this->lessonCount,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
