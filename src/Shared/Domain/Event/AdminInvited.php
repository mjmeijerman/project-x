<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Id;

/**
 * Fact: it happened. Recorded into the outbox in the same transaction as the row.
 */
final readonly class AdminInvited implements DomainEvent
{
    public function __construct(private Id $eventId, private \DateTimeImmutable $occurredAt, private string $adminId, private string $name, private string $email, private \DateTimeImmutable $expiresAt) {}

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
        return 'admin.admin_invited';
    }

    public function adminId(): string
    {
        return $this->adminId;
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

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'admin_id' => $this->adminId,
            'name' => $this->name,
            'email' => $this->email,
            'expires_at' => $this->expiresAt->format(\DATE_ATOM),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
