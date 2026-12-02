<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain\Event;

use Credentia\Shared\Domain\Event\DomainEvent;
use Credentia\Shared\Domain\Id;

/**
 * Intent event: someone asked to publish a failed outbox message again. The admin
 * panel dispatches it; a listener turns it into a command, so a retry is a step in
 * the same chain as every other write and is logged with a correlation id.
 * It never leaves this context.
 */
final readonly class OutboxRetryRequested implements DomainEvent
{
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private Id $messageEventId,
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
        return 'enrollment.outbox_retry_requested';
    }

    public function messageEventId(): Id
    {
        return $this->messageEventId;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return [
            'message_event_id' => $this->messageEventId->toString(),
            'occurred_at' => $this->occurredAt->format(\DATE_ATOM),
        ];
    }
}
