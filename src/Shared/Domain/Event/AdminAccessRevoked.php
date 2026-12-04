<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Id;

/**
 * Fact: this admin can no longer sign in.
 *
 * It names the account and keeps the name, because the row is still there and still
 * readable: revoking is not removing.
 */
final readonly class AdminAccessRevoked implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private string $adminId,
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
        return 'admin.access_revoked';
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

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'admin_id' => $this->adminId,
            'name' => $this->name,
            'email' => $this->email,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
