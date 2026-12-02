<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Event;

use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Intent event: someone asked to add a lesson to a course. The controller dispatches it; a listener turns it into a command.
 * It never leaves this context.
 */
final readonly class LessonAdditionRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $courseId,
        private Id $lessonId,
        private string $title,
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
        return 'catalog.lesson_addition_requested';
    }

    public function courseId(): Id
    {
        return $this->courseId;
    }

    public function lessonId(): Id
    {
        return $this->lessonId;
    }

    public function title(): string
    {
        return $this->title;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'course_id' => $this->courseId->toString(),
            'lesson_id' => $this->lessonId->toString(),
            'title' => $this->title,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
