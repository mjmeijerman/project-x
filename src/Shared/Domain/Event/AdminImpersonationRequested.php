<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Id;

/**
 * Intent: an admin asked to look through a learner's eyes, or to stop doing that.
 *
 * One event for both directions, because they are one thing with a boolean: the same
 * pair of ids, the same instant, the same audit trail. The ids are strings because a
 * panel account has an auto-increment key and a learner has a UUID.
 */
final readonly class AdminImpersonationRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private string $adminId,
        private string $traineeId,
        private bool $stopping,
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
        return 'admin.admin_impersonation_requested';
    }

    public function adminId(): string
    {
        return $this->adminId;
    }

    public function traineeId(): string
    {
        return $this->traineeId;
    }

    public function isStopping(): bool
    {
        return $this->stopping;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'admin_id' => $this->adminId,
            'trainee_id' => $this->traineeId,
            'stopping' => $this->stopping,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
