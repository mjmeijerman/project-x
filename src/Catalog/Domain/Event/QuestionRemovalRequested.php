<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent event: one question was taken out of a lesson's quiz or out of the exam.
 *
 * Removing is not the same as authoring an empty question: the set closes the gap in its
 * positions and Enrollment must hear about it, or a trainee is asked something that is no
 * longer on the test.
 */
final readonly class QuestionRemovalRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $courseId,
        private string $ownerType,
        private Id $ownerId,
        private Id $questionId,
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
        return 'catalog.question_removal_requested';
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

    public function questionId(): Id
    {
        return $this->questionId;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'course_id' => $this->courseId->toString(),
            'owner_type' => $this->ownerType,
            'owner_id' => $this->ownerId->toString(),
            'question_id' => $this->questionId->toString(),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
