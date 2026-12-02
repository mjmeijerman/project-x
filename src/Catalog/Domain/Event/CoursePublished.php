<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Event;

use Credentia\Catalog\Domain\Curriculum;
use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Fact event: the course may be enrolled in. Carries the full curriculum, so
 * Enrollment can build its projection without calling back.
 */
final readonly class CoursePublished implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $courseId,
        private Curriculum $curriculum,
        private int $version,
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
        return 'catalog.course_published';
    }

    public function courseId(): Id
    {
        return $this->courseId;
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
            'version' => $this->version,
            'status' => 'published',
            'lessons' => CurriculumPayload::lessons($this->curriculum),
            'prerequisites' => CurriculumPayload::prerequisites($this->curriculum),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
