<?php

declare(strict_types=1);

namespace Credentia\Catalog\Infrastructure\Persistence;

use Credentia\Shared\Application\CorrelationContext;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Event\RehydratedEvent;
use Credentia\Shared\Domain\Id;

/**
 * Publishes the catalog outbox and marks each message dispatched.
 *
 * This is the only path a Catalog fact takes into another context: the in-request
 * dispatch reaches Catalog's own listeners, the relay reaches everybody else. A
 * message whose listener throws stays pending and shows up in Horizon.
 */
final readonly class OutboxRelay
{
    public function __construct(
        private EventDispatcher $events,
        private CorrelationContext $correlation,
    ) {}

    public function relay(int $limit = 100): int
    {
        $published = 0;

        /** @var OutboxMessageRecord $message */
        foreach (OutboxMessageRecord::query()->where('status', OutboxMessageRecord::PENDING)->orderBy('occurred_at')->limit($limit)->get() as $message) {
            $event = new RehydratedEvent(
                Id::fromString($message->event_id),
                new \DateTimeImmutable($message->occurred_at),
                $message->event_name,
                $message->payload,
            );

            // The consumer inherits the id of the request that wrote this message
            // (ADR-0003), so one chain is one correlation id in the logs.
            $this->correlation->start($message->correlation_id);

            try {
                $this->events->dispatch($event);
            } catch (\Throwable $failure) {
                OutboxMessageRecord::query()->where('event_id', $message->event_id)->update([
                    'attempts' => $message->attempts + 1,
                    'last_error' => $failure->getMessage(),
                ]);

                throw $failure;
            } finally {
                $this->correlation->clear();
            }

            OutboxMessageRecord::query()->where('event_id', $message->event_id)->update([
                'status' => OutboxMessageRecord::DISPATCHED,
                'attempts' => $message->attempts + 1,
                'last_error' => null,
            ]);

            $published++;
        }

        return $published;
    }
}
