<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Id;

/**
 * Intent: an admin asked for this. One dispatch, one listener, one command.
 */
final readonly class AdminPasswordSetRequested implements DomainEvent
{
    public function __construct(private Id $eventId, private \DateTimeImmutable $occurredAt, private string $adminId, private string $passwordHash) {}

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
        return 'admin.admin_password_set_requested';
    }

    public function adminId(): string
    {
        return $this->adminId;
    }

    /**
     * The hash, never the password: a mail link, a log line and an outbox row are all
     * places a plaintext password must never reach.
     */
    public function passwordHash(): string
    {
        return $this->passwordHash;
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
