<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Fact event: one learner's checklist item now reads the way they said.
 *
 * It carries no progress and opens no door: no completion rule, no exam and no
 * certificate reads it, and a lesson where every item is ticked is a lesson whose items
 * are ticked.
 */
final readonly class LessonChecklistItemToggled implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $enrollmentId,
        private Id $lessonId,
        private string $itemKey,
        private bool $checked,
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
        return 'enrollment.lesson_checklist_item_toggled';
    }

    public function enrollmentId(): Id
    {
        return $this->enrollmentId;
    }

    public function lessonId(): Id
    {
        return $this->lessonId;
    }

    public function itemKey(): string
    {
        return $this->itemKey;
    }

    public function checked(): bool
    {
        return $this->checked;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'enrollment_id' => $this->enrollmentId->toString(),
            'lesson_id' => $this->lessonId->toString(),
            'item_key' => $this->itemKey,
            'checked' => $this->checked,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
