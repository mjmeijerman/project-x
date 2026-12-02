<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Event;

use Credentia\Shared\Domain\Id;

/**
 * An event read back from the outbox.
 *
 * The relay publishes these: the row is the source of truth for a message that
 * already left its context, and a consumer that needs a typed class translates
 * the payload in its own listener.
 */
final readonly class RehydratedEvent implements DomainEvent
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        private Id $eventId,
        private \DateTimeImmutable $occurredAt,
        private string $eventName,
        private array $payload,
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
        return $this->eventName;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }
}
