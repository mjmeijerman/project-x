<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Persistence;

use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Clock;
use Credentia\Shared\Domain\Event\DomainEvent;

/**
 * Dedupes on the event id before applying anything.
 *
 * The outbox retries, so the same fact event may arrive more than once; a second
 * delivery must never apply twice (a second certificate is the failure this
 * prevents).
 */
final readonly class IdempotentEventConsumer
{
    public function __construct(
        private EventDispatcher $events,
        private Clock $clock,
    ) {}

    /**
     * @return bool true when the event was applied, false when it was a re-delivery
     */
    public function consume(DomainEvent $event): bool
    {
        $inserted = ProcessedEventRecord::query()->insertOrIgnore([
            'event_id' => $event->eventId()->toString(),
            'processed_at' => $this->clock->now()->format('Y-m-d H:i:s'),
        ]);

        if ($inserted === 0) {
            return false;
        }

        $this->events->dispatch($event);

        return true;
    }
}
