<?php

declare(strict_types=1);

namespace Credentia\Shared\Infrastructure\Appearance;

use Credentia\Shared\Application\CorrelationContext;
use Credentia\Shared\Application\EventDispatcher;
use Credentia\Shared\Domain\Event\RehydratedEvent;
use Credentia\Shared\Domain\Id;

/**
 * Publishes the shared outbox and marks each message dispatched.
 *
 * The appearance fact has no consumer today; it is queued in the same transaction as
 * the row anyway, because "appearance changed" is what a later consumer (a cache
 * warmer, a static export, a mail template) will ask for, and an outbox that starts
 * empty on that day is an outbox nobody trusts.
 */
final readonly class SharedOutboxRelay
{
    public function __construct(
        private EventDispatcher $events,
        private CorrelationContext $correlation,
    ) {}

    public function relay(int $limit = 100): int
    {
        $published = 0;

        /** @var SharedOutboxMessageRecord $message */
        foreach (SharedOutboxMessageRecord::query()->where('status', SharedOutboxMessageRecord::PENDING)->orderBy('occurred_at')->limit($limit)->get() as $message) {
            $event = new RehydratedEvent(
                Id::fromString($message->event_id),
                new \DateTimeImmutable($message->occurred_at),
                $message->event_name,
                $message->payload,
            );

            $this->correlation->start($message->correlation_id);

            try {
                $this->events->dispatch($event);
            } catch (\Throwable $failure) {
                SharedOutboxMessageRecord::query()->where('event_id', $message->event_id)->update([
                    'attempts' => $message->attempts + 1,
                    'last_error' => $failure->getMessage(),
                ]);

                throw $failure;
            } finally {
                $this->correlation->clear();
            }

            SharedOutboxMessageRecord::query()->where('event_id', $message->event_id)->update([
                'status' => SharedOutboxMessageRecord::DISPATCHED,
                'attempts' => $message->attempts + 1,
                'last_error' => null,
            ]);

            $published++;
        }

        return $published;
    }
}
