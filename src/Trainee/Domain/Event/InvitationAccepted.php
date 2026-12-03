<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Fact: the trainee chose a password and the account became active.
 *
 * The event says that an account exists; it never carries the password or its hash.
 */
final readonly class InvitationAccepted implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $traineeId,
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
        return 'trainee.invitation_accepted';
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'trainee_id' => $this->traineeId->toString(),
            'email' => $this->email,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
