<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Fact event: one field of a course now has its value per locale.
 *
 * It carries every locale of that field, not only the one that was written, so the
 * consumer can store a row and fall back to Dutch without a second delivery.
 */
final readonly class ContentTranslated implements DomainEvent
{
    /**
     * @param  array<string, string>  $translations  locale => value
     */
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $courseId,
        private string $entityType,
        private Id $entityId,
        private string $field,
        private array $translations,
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
        return 'catalog.content_translated';
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'course_id' => $this->courseId->toString(),
            'entity_type' => $this->entityType,
            'entity_id' => $this->entityId->toString(),
            'field' => $this->field,
            'translations' => $this->translations,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
