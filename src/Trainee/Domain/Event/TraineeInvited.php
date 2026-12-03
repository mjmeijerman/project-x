<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Fact: a trainee account exists and an invitation is on its way.
 *
 * It carries the enrollment id reserved for this trainee, because Enrollment has to
 * enrol them from this event and a re-delivered message must not enrol them twice.
 * It does not carry the token: the token is minted, mailed and forgotten, and the
 * only copy that survives is the hash in the trainees row.
 */
final readonly class TraineeInvited implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $traineeId,
        private string $name,
        private string $email,
        private \DateTimeImmutable $expiresAt,
        private ?Id $courseId,
        private ?Id $enrollmentId,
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
        return 'trainee.trainee_invited';
    }

    public function traineeId(): Id
    {
        return $this->traineeId;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function courseId(): ?Id
    {
        return $this->courseId;
    }

    public function enrollmentId(): ?Id
    {
        return $this->enrollmentId;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'trainee_id' => $this->traineeId->toString(),
            'name' => $this->name,
            'email' => $this->email,
            'expires_at' => $this->expiresAt->format(\DATE_ATOM),
            'course_id' => $this->courseId?->toString(),
            'enrollment_id' => $this->enrollmentId?->toString(),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
