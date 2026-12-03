<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Id;

/**
 * Fact: the admin is back at the panel.
 *
 * Every start has one of these, because the logout while impersonating goes through the
 * same path: a session that ends silently leaves a start with no end in the trail.
 */
final readonly class AdminImpersonationStopped implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private string $adminId,
        private string $traineeId,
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
        return 'admin.impersonation_stopped';
    }

    public function adminId(): string
    {
        return $this->adminId;
    }

    public function traineeId(): string
    {
        return $this->traineeId;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'admin_id' => $this->adminId,
            'trainee_id' => $this->traineeId,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
