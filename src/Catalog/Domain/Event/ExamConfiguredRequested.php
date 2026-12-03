<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent event: someone set the pass mark of a course's final exam.
 */
final readonly class ExamConfiguredRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $courseId,
        private int $passMark,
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
        return 'catalog.exam_configured_requested';
    }

    public function courseId(): Id
    {
        return $this->courseId;
    }

    public function passMark(): int
    {
        return $this->passMark;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'course_id' => $this->courseId->toString(),
            'pass_mark' => $this->passMark,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
