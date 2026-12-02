<?php

declare(strict_types=1);

namespace Credentia\Catalog\Domain\Event;

use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Fact event: the course exists, as a draft.
 *
 * Nothing outside Catalog acts on it (a draft has no curriculum to consume yet);
 * it is recorded so "when was this course created" is not a gap in the log.
 */
final readonly class CourseDrafted implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $courseId,
        private string $code,
        private string $title,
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
        return 'catalog.course_drafted';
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
            'code' => $this->code,
            'title' => $this->title,
            'version' => $this->version,
            'status' => 'draft',
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
