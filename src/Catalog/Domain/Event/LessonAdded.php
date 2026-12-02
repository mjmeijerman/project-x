<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Event;

use Credentia\Catalog\Domain\Curriculum;
use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Fact event: a lesson joined the curriculum, and the whole curriculum is in the
 * payload so a consumer never has to ask Catalog what the course looks like now.
 */
final readonly class LessonAdded implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $courseId,
        private Id $lessonId,
        private Curriculum $curriculum,
        private int $version,
        private string $status,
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
        return 'catalog.lesson_added';
    }

    public function courseId(): Id
    {
        return $this->courseId;
    }

    public function lessonId(): Id
    {
        return $this->lessonId;
    }

    public function version(): int
    {
        return $this->version;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'course_id' => $this->courseId->toString(),
            'lesson_id' => $this->lessonId->toString(),
            'version' => $this->version,
            'status' => $this->status,
            'lessons' => CurriculumPayload::lessons($this->curriculum),
            'prerequisites' => CurriculumPayload::prerequisites($this->curriculum),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
