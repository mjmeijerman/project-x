<?php

declare(strict_types=1);

namespace Vakproef\Catalog\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent event: someone wrote (or rewrote) one question of a set.
 *
 * The payload is the question as the form holds it: every locale, every option and
 * which option is correct. Which of those is legal is the aggregate's decision, not the
 * form's.
 */
final readonly class QuestionAuthoredRequested implements DomainEvent
{
    /**
     * @param  array<string, string>  $prompt  locale => value
     * @param  array<string, string>  $explanation  locale => value
     * @param  list<array{option_id: string, label: array<string, string>, correct: bool}>  $options
     */
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $courseId,
        private string $ownerType,
        private Id $ownerId,
        private Id $questionId,
        private array $prompt,
        private array $explanation,
        private array $options,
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
        return 'catalog.question_authored_requested';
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
     * @return array<string, string>
     */
    public function prompt(): array
    {
        return $this->prompt;
    }

    /**
     * @return array<string, string>
     */
    public function explanation(): array
    {
        return $this->explanation;
    }

    /**
     * @return list<array{option_id: string, label: array<string, string>, correct: bool}>
     */
    public function options(): array
    {
        return $this->options;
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
            'prompt' => $this->prompt,
            'explanation' => $this->explanation,
            'options' => $this->options,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
