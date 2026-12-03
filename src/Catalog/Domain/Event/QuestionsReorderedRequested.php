<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent event: the questions of a set were put in a new order.
 */
final readonly class QuestionsReorderedRequested implements DomainEvent
{
    /**
     * @param  list<Id>  $questionIds
     */
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $courseId,
        private string $ownerType,
        private Id $ownerId,
        private array $questionIds,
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
        return 'catalog.questions_reordered_requested';
    }

    public function courseId(): Id
    {
        return $this->courseId;
    }

    public function ownerType(): string
    {
        return $this->ownerType;
    }

    public function ownerId(): Id
    {
        return $this->ownerId;
    }

    /**
     * @return list<Id>
     */
    public function questionIds(): array
    {
        return $this->questionIds;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $ids = [];

        foreach ($this->questionIds as $questionId) {
            $ids[] = $questionId->toString();
        }

        return [
            'course_id' => $this->courseId->toString(),
            'owner_type' => $this->ownerType,
            'owner_id' => $this->ownerId->toString(),
            'question_ids' => $ids,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
