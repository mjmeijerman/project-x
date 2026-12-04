<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Infrastructure\Persistence;

use Vakproef\Shared\Application\Outbox\OutboxFailure;
use Vakproef\Shared\Application\Outbox\RelayReport;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Infrastructure\Outbox\OutboxPublishing;
use Vakproef\Shared\Infrastructure\Outbox\OutboxReopening;

/**
 * Publishes the enrollment outbox and marks each message.
 *
 * This is the context that hears most facts, so its relay is the one an operator watches:
 * a refusal here - a course that is not published, a seat that cannot be granted - is
 * finished on the first attempt, and the row behind it still publishes on the same pass.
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
