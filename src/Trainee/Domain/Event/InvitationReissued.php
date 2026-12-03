<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Fact: a new invitation replaced the old token, and the old link stopped working.
 */
final readonly class InvitationReissued implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $traineeId,
        private string $email,
        private \DateTimeImmutable $expiresAt,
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
        return 'trainee.invitation_reissued';
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'trainee_id' => $this->traineeId->toString(),
            'email' => $this->email,
            'expires_at' => $this->expiresAt->format(\DATE_ATOM),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
