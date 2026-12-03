<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent event: someone set one field of a course, a lesson, a question or an option in
 * one locale. The panel and the seeder both come through here, so a course written by
 * hand and a course written by the seeder are the same kind of write.
 */
final readonly class ContentTranslationRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $courseId,
        private string $entityType,
        private Id $entityId,
        private string $field,
        private string $locale,
        private string $value,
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
        return 'catalog.content_translation_requested';
    }

    public function courseId(): Id
    {
        return $this->courseId;
    }

    public function entityType(): string
    {
        return $this->entityType;
    }

    public function entityId(): Id
    {
        return $this->entityId;
    }

    public function field(): string
    {
        return $this->field;
    }

    public function locale(): string
    {
        return $this->locale;
    }

    public function value(): string
    {
        return $this->value;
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
            'locale' => $this->locale,
            'value' => $this->value,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
