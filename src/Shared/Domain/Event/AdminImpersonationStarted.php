<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Id;

/**
 * Fact: this admin is signed in as this learner.
 *
 * Recorded on the shared outbox in the same request that opened the session, so the
 * answer to "who looked at this learner's data" is a row, not a guess.
 */
final readonly class AdminImpersonationStarted implements DomainEvent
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
        return 'admin.impersonation_started';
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
