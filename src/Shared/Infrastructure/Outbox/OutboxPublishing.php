<?php

declare(strict_types=1);

namespace Vakproef\Shared\Infrastructure\Outbox;

use Illuminate\Support\Facades\Log;
use Vakproef\Shared\Application\CorrelationContext;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Event\RehydratedEvent;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Id;

/**
 * Publishes one outbox message and decides what the failure, if any, means.
 *
 * One class and five tables: every context's relay asks this, and applies the answer to
 * its own row. It never throws - the throw is the thing that used to stop the whole
 * batch, so a row that fails is a row that failed, not a pass that ended - and it never
 * decides that a failure is someone else's problem.
 *
 * The classification is the point of the class:
 *
 * - a `DomainRuleViolation` is a refusal, and a refusal is final on the first attempt.
 *   Waiting a minute and trying again is what turned `trainee.trainee_invited` into six
 *   attempts at something the world was never going to allow.
 * - anything else is a failure that may pass - a database that went away, a listener
 *   with a bug, a payload that arrived before its projection. It stays pending until
 *   `outbox.max_attempts` is reached, and only a person can re-open it after that.
 */
final readonly class OutboxPublishing
{
    public function __construct(
        private EventDispatcher $events,
        private CorrelationContext $correlation,
        private Clock $clock,
        private OutboxLimits $limits,
    ) {}

    /**
     * @param  array{event_id: string, event_name: string, payload: array<string, mixed>, occurred_at: string, correlation_id: string|null, attempts: int}  $message
     */
    public function publish(array $message): OutboxOutcome
    {
        $attempts = $message['attempts'] + 1;

        try {
            // The consumer inherits the id of the request that wrote the message
            // (ADR-0003), so one chain is one correlation id in the logs. Inside the
            // try on purpose: a row with an unusable correlation id is a row that
            // fails, never a pass that stops.
            $this->correlation->start($message['correlation_id']);

            $this->events->dispatch(new RehydratedEvent(
                Id::fromString($message['event_id']),
                new \DateTimeImmutable($message['occurred_at']),
                $message['event_name'],
                $message['payload'],
            ));
        } catch (\Throwable $failure) {
            return $this->afterFailure($message['event_name'], $failure, $attempts);
        } finally {
            $this->correlation->clear();
        }

        return OutboxOutcome::dispatched($attempts);
    }

    private function afterFailure(string $eventName, \Throwable $failure, int $attempts): OutboxOutcome
    {
        $reason = $failure->getMessage();

        if ($failure instanceof DomainRuleViolation) {
            return $this->fail($eventName, $reason, $failure->errorCode(), $attempts, 'refused');
        }

        if ($attempts >= $this->limits->maxAttempts()) {
            return $this->fail($eventName, $reason, OutboxOutcome::RETRY_LIMIT, $attempts, 'out of attempts');
        }

        Log::warning('outbox: {event} failed, will be tried again', [
            'event' => $eventName,
            'attempt' => $attempts,
            'reason' => $reason,
        ]);

        return OutboxOutcome::retried($attempts, $reason, $failure::class);
    }

    private function fail(string $eventName, string $reason, string $code, int $attempts, string $because): OutboxOutcome
    {
        Log::error('outbox: {event} failed for good ({because})', [
            'event' => $eventName,
            'attempts' => $attempts,
            'code' => $code,
            'reason' => $reason,
            'because' => $because,
        ]);

        return OutboxOutcome::failed($attempts, $reason, $code, $this->clock->now());
    }
}
