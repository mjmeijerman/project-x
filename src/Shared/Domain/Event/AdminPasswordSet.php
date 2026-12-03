<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Id;

/**
 * Fact: it happened. Recorded into the outbox in the same transaction as the row.
 */
final readonly class AdminPasswordSet implements DomainEvent
{
    public function __construct(private Id $eventId, private \DateTimeImmutable $occurredAt, private string $adminId) {}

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
        return 'admin.admin_password_set';
    }

    public function adminId(): string
    {
        return $this->adminId;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'admin_id' => $this->adminId,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
