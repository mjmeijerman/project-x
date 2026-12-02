<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Infrastructure\Persistence;

use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Event\RehydratedEvent;
use Credentia\Shared\Domain\Id;

/**
 * Publishes pending outbox messages and marks them dispatched.
 *
 * A message whose listener throws stays pending, gets its attempt count and the
 * error recorded, and the throw is re-thrown so the queued relay job fails and
 * shows up in Horizon instead of disappearing.
 */
final readonly class OutboxRelay
{
    public function __construct(private EventDispatcher $events) {}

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

            try {
                $this->events->dispatch($event);
            } catch (\Throwable $failure) {
                OutboxMessageRecord::query()->where('event_id', $message->event_id)->update([
                    'attempts' => $message->attempts + 1,
                    'last_error' => $failure->getMessage(),
                ]);

                throw $failure;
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
