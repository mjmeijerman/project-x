<?php

declare(strict_types=1);

namespace Vakproef\Trainee\Infrastructure\Persistence;

use Vakproef\Shared\Application\CorrelationContext;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Event\RehydratedEvent;
use Vakproef\Shared\Domain\Id;

/**
 * Publishes the trainee outbox and marks each message dispatched.
 *
 * A message whose listener throws stays pending with its attempt count and the error,
 * and the throw is re-thrown: a seat that Enrollment never received has to be visible,
 * not swallowed.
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

    private function publish(OutboxMessageRecord $message): void
    {
        $event = new RehydratedEvent(
            Id::fromString($message->event_id),
            new \DateTimeImmutable($message->occurred_at),
            $message->event_name,
            $message->payload,
        );

        $this->correlation->start((string) $message->correlation_id);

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
