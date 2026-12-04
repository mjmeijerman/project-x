<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Event;

use Vakproef\Shared\Domain\Account\AccountRemoval;
use Vakproef\Shared\Domain\Id;

/**
 * Intent: an admin asked for an account to lose its access, or to be removed.
 *
 * The panel dispatches this and nothing else. Which verb was chosen, who asked, and the
 * address somebody typed to confirm a delete travel with it, because the command that
 * decides refuses without them.
 */
final readonly class AdminRemovalRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private string $adminId,
        private string $requestedBy,
        private AccountRemoval $removal,
        private string $confirmedEmail,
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
        return 'admin.removal_requested';
    }

    public function adminId(): string
    {
        return $this->adminId;
    }

    public function requestedBy(): string
    {
        return $this->requestedBy;
    }

    public function removal(): AccountRemoval
    {
        return $this->removal;
    }

    public function confirmedEmail(): string
    {
        return $this->confirmedEmail;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'admin_id' => $this->adminId,
            'requested_by' => $this->requestedBy,
            'removal' => $this->removal->value,
            'confirmed_email' => $this->confirmedEmail,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
