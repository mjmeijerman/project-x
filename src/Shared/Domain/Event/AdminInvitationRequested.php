<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Id;

/**
 * Intent: an admin asked for this. One dispatch, one listener, one command.
 */
final readonly class AdminInvitationRequested implements DomainEvent
{
    public function __construct(private Id $eventId, private \DateTimeImmutable $occurredAt, private string $adminId, private string $name, private string $email) {}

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
        return 'admin.admin_invitation_requested';
    }

    /**
     * The admin's row id, as a string: a panel account has an auto-increment key, not a
     * UUID, so this is deliberately not the shared Id value object.
     */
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
