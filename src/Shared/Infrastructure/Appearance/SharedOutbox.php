<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Appearance;

use Credentia\Shared\Application\CorrelationContext;
use Credentia\Shared\Application\Outbox;
use Credentia\Shared\Domain\Event\DomainEvent;

/**
 * Outbox in the shared schema, written inside the caller's transaction.
 */
final readonly class SharedOutbox implements Outbox
{
    public function __construct(private CorrelationContext $correlation) {}

    public function record(DomainEvent $event): void
    {
        SharedOutboxMessageRecord::query()->create([
            'event_id' => $event->eventId()->toString(),
            'event_name' => $event->eventName(),
            'payload' => $event->payload(),
            'occurred_at' => $event->occurredAt()->format('Y-m-d H:i:s'),
            'correlation_id' => $this->correlation->current()->toString(),
            'status' => SharedOutboxMessageRecord::PENDING,
            'attempts' => 0,
        ]);
    }
}
