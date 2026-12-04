<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Fact: this trainee can no longer sign in.
 *
 * The account is still there, with the name on it, so the seats and the certificates
 * that name them keep reading correctly.
 */
final readonly class TraineeAccessRevoked implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $traineeId,
        private string $name,
        private string $email,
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
        return 'trainee.access_revoked';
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

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'trainee_id' => $this->traineeId->toString(),
            'name' => $this->name,
            'email' => $this->email,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
