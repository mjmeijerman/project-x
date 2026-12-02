<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain\Event;

use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Intent event: someone asked to record a completed lesson.
 */
final readonly class LessonCompletionRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $enrollmentId,
        private Id $lessonId,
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
        return 'enrollment.lesson_completion_requested';
    }

    public function enrollmentId(): Id
    {
        return $this->enrollmentId;
    }

    public function lessonId(): Id
    {
        return $this->lessonId;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'enrollment_id' => $this->enrollmentId->toString(),
            'lesson_id' => $this->lessonId->toString(),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
