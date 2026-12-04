<?php

declare(strict_types=1);

namespace Vakproef\Certification\Infrastructure\Persistence;

use Vakproef\Shared\Application\Outbox\OutboxFailure;
use Vakproef\Shared\Application\Outbox\RelayReport;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Infrastructure\Outbox\OutboxPublishing;
use Vakproef\Shared\Infrastructure\Outbox\OutboxReopening;

/**
 * Publishes the certification outbox and marks each message.
 *
 * A certificate that was issued and never announced is worse than one announced twice:
 * the row keeps its attempt count and its reason, and only a person re-opens it.
 */
final readonly class OutboxRelay
{
    public function __construct(
        private OutboxPublishing $publishing,
        private OutboxReopening $reopening,
    ) {}

    /**
     * Publishes what is pending, oldest fact first, and never stops on a failure.
     *
     * A message that cannot be published is a message that failed - it gets its attempt
     * count, its reason and, when there is no point in trying again, its `failed` status
     * on its own row - and the pass continues with the next one. One refusing listener
     * used to end the batch, which is how a row behind it waited forever.
     */
    public function relay(int $limit = 100): RelayReport
    {
        $report = new RelayReport;

        /** @var OutboxMessageRecord $message */
        foreach (OutboxMessageRecord::query()->where('status', OutboxMessageRecord::PENDING)->orderBy('sequence')->limit($limit)->get() as $message) {
            $outcome = $this->publishing->publish([
                'event_id' => (string) $message->event_id,
                'event_name' => (string) $message->event_name,
                'payload' => $message->payload,
                'occurred_at' => (string) $message->occurred_at,
                'correlation_id' => $message->correlation_id === null ? null : (string) $message->correlation_id,
                'attempts' => (int) $message->attempts,
            ]);

            OutboxMessageRecord::query()->where('event_id', $message->event_id)->update($outcome->attributes());

            $report = $outcome->isDispatched()
                ? $report->withDispatched()
                : $report->withFailure(new OutboxFailure((string) $outcome->reason, (string) $outcome->code));
        }

        return $report;
    }

    /**
     * One row, back in the queue: the operator's "Opnieuw", and nothing else moves.
     */
    public function reopen(Id $eventId): bool
    {
        return $this->reopening->reopen(OutboxMessageRecord::query(), $eventId);
    }
}
