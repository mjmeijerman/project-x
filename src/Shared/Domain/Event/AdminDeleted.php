<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Id;

/**
 * Fact: the person behind this admin account was removed.
 *
 * Only the id travels: the name and the address are what deletion took away, and a fact
 * that repeats them in a table nobody deletes would undo the deletion.
 */
final readonly class AdminDeleted implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private string $adminId,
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
        return 'admin.deleted';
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
