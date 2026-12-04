<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Event;

use Vakproef\Shared\Domain\Account\AccountRemoval;
use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent: an admin asked for a trainee account to lose its access, or to be removed.
 *
 * The typed confirmation travels with it only when the verb is delete; a revoke has
 * nothing to confirm, because the row and every record that names it survive.
 */
final readonly class TraineeRemovalRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $traineeId,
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
        return 'trainee.removal_requested';
    }

    public function traineeId(): Id
    {
        return $this->traineeId;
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
            'trainee_id' => $this->traineeId->toString(),
            'removal' => $this->removal->value,
            'confirmed_email' => $this->confirmedEmail,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
