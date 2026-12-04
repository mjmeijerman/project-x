<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent: an admin takes another account's second factor away, so that account enrols
 * again at its next sign-in. "Lost my phone and my recovery codes" ends here.
 *
 * The actor travels with it because clearing somebody else's factor is a change to
 * their ability to sign in, and an operator reading the outbox has to see who did it.
 * An actor who is the target is refused by the command, not by this event: the
 * controller refuses first with a sentence, and the command refuses again because a
 * controller is not the place a rule is safe.
 */
final readonly class TraineeTwoFactorClearRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private string $traineeId,
        private string $actorId,
        private string $reason,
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
        return 'trainee.two_factor_clear_requested';
    }

    public function traineeId(): string
    {
        return $this->traineeId;
    }

    public function actorId(): string
    {
        return $this->actorId;
    }

    /**
     * "admin_cleared" or "recovery_code_used": the two ways a factor ends, and the
     * difference an operator asks about.
     */
    public function reason(): string
    {
        return $this->reason;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'trainee_id' => $this->traineeId,
            'actor_id' => $this->actorId,
            'reason' => $this->reason,
        ];
    }
}
