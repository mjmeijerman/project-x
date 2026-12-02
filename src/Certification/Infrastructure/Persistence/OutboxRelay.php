<?php

declare(strict_types=1);

namespace Credentia\Certification\Infrastructure\Persistence;

use Credentia\Shared\Application\CorrelationContext;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Event\RehydratedEvent;
use Credentia\Shared\Domain\Id;

/**
 * Publishes the pending messages of this context's outbox.
 *
 * Deliberately separate from the other contexts' relays: each context owns its
 * connection and its table, and a shared relay would have to know every schema.
 *
 * The consumer inherits the correlation id of the request that caused the fact, which
 * is what makes "why was this certificate issued" one log query instead of two.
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
            $this->publish($message);

            $published++;
        }

        return $published;
    }

    public function retry(Id $eventId): bool
    {
        $message = OutboxMessageRecord::query()->find($eventId->toString());

        if (! $message instanceof OutboxMessageRecord) {
            return false;
        }

        $this->publish($message);

        return true;
    }

    private function publish(OutboxMessageRecord $message): void
    {
        $event = new RehydratedEvent(
            Id::fromString($message->event_id),
            new \DateTimeImmutable($message->occurred_at),
            $message->event_name,
            $message->payload,
        );

        // The message carries the id of the request that wrote it; every log line of
        // the consumer, and every fact it writes in turn, continues that id.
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
    }
}
