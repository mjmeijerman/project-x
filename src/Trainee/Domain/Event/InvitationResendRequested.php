<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Domain\Event;

use Vakproef\Shared\Domain\Event\DomainEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Intent: someone asked for a new invitation link, because the old one expired or was
 * lost. The two callers - the admin's "opnieuw uitnodigen" and the form on the expired
 * page - dispatch this same event, which is why it names an address and not an id.
 */
final readonly class InvitationResendRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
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
        return 'trainee.invitation_resend_requested';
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
            'email' => $this->email,
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
