<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent event: someone asked to tick or untick one item of a lesson's checklist.
 *
 * The checkbox is a form submit, so this event is the whole of the request: which lesson,
 * which item, and the state the learner wants it in. Nothing is stored until a listener
 * has asked the aggregate to record it.
 */
final readonly class LessonChecklistItemToggleRequested implements DomainEvent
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
        return 'enrollment.lesson_checklist_item_toggle_requested';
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
