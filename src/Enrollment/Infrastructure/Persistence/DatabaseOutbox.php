<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Vakproef\Shared\Application\CorrelationContext;
use Vakproef\Shared\Application\Outbox;
use Vakproef\Shared\Domain\Event\DomainEvent;

/**
 * Outbox in the enrollment schema, written inside the caller's transaction.
 */
final readonly class DatabaseOutbox implements Outbox
{
    public function __construct(private CorrelationContext $correlation) {}

    public function record(DomainEvent $event): void
    {
        OutboxMessageRecord::query()->create([
            'event_id' => $event->eventId()->toString(),
            'event_name' => $event->eventName(),
            'payload' => $event->payload(),
            'occurred_at' => $event->occurredAt()->format('Y-m-d H:i:s'),
            'correlation_id' => $this->correlation->current()->toString(),
            'status' => OutboxMessageRecord::PENDING,
            'attempts' => 0,
        ]);
    }
}
