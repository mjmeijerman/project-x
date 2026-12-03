<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent event: a trainee submitted answers to a lesson quiz or to the final exam.
 *
 * The answers travel as submitted; the command that follows grades them against the
 * stored question set and records what came out, so no score is ever a value the browser
 * chose.
 */
final readonly class QuizAttemptRequested implements DomainEvent
{
    /**
     * @param  array<string, string>  $answers  question id => option id
     */
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $enrollmentId,
        private string $ownerType,
        private Id $ownerId,
        private array $answers,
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
        return 'enrollment.quiz_attempt_requested';
    }

    public function enrollmentId(): Id
    {
        return $this->enrollmentId;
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
     * @return array<string, string>
     */
    public function answers(): array
    {
        return $this->answers;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'enrollment_id' => $this->enrollmentId->toString(),
            'owner_type' => $this->ownerType,
            'owner_id' => $this->ownerId->toString(),
            'answers' => $this->answers,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
