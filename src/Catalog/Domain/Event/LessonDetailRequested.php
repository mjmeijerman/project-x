<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent event: someone set how long a lesson takes.
 */
final readonly class LessonDetailRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $courseId,
        private Id $lessonId,
        private int $minutes,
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
        return 'catalog.lesson_detail_requested';
    }

    public function courseId(): Id
    {
        return $this->courseId;
    }

    public function lessonId(): Id
    {
        return $this->lessonId;
    }

    public function minutes(): int
    {
        return $this->minutes;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'course_id' => $this->courseId->toString(),
            'lesson_id' => $this->lessonId->toString(),
            'minutes' => $this->minutes,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
