<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Persistence;

use Credentia\Shared\Application\CorrelationContext;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Event\RehydratedEvent;
use Credentia\Shared\Domain\Id;

/**
 * Publishes pending outbox messages and marks them dispatched.
 *
 * A message whose listener throws stays pending, gets its attempt count and the
 * error recorded, and the throw is re-thrown so the queued relay job fails and
 * shows up in Horizon instead of disappearing.
 *
 * `retry()` is the same publish for one message, which is what the admin's retry
 * action ends up calling: one code path, so a retry cannot behave differently from
 * the relay that failed.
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
    }
}
