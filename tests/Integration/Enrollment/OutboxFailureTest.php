<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Vakproef\Enrollment\Domain\Exception\CourseNotPublished;
use Vakproef\Enrollment\Infrastructure\Persistence\OutboxRelay;
use Vakproef\Shared\Domain\Event\RehydratedEvent;
use Vakproef\Shared\Domain\Id;

/*
 * What a relay does with a message it cannot publish.
 *
 * The rule the operator asked for: a refusal is not a timing problem, so it is not
 * retried forever, and it is not allowed to stop the messages behind it either. Both
 * halves of that are asserted here on rows, because a row is what an operator sees.
 */

beforeEach(function (): void {
    emptyEnrollmentSchema();
});

const REFUSED = 'enrollment.refused_fact';
const HEALTHY = 'enrollment.healthy_fact';

function failWhenListeningFor(string $eventName, Throwable $failure): void
{
    Event::listen(RehydratedEvent::class, function (RehydratedEvent $event) use ($eventName, $failure): void {
        if ($event->eventName() === $eventName) {
            throw $failure;
        }
    });
}

function queuedMessage(int $seed, string $eventName): string
{
    $eventId = uuid($seed)->toString();

    DB::connection('enrollment')->table('outbox_messages')->insert([
        'event_id' => $eventId,
        'event_name' => $eventName,
        'payload' => '{}',
        'occurred_at' => '2026-01-01 09:00:00',
        'correlation_id' => uuid($seed + 500)->toString(),
        'status' => 'pending',
        'attempts' => 0,
        'last_error' => null,
    ]);

    return $eventId;
}

/**
 * @return array<string, mixed>
 */
function outboxMessage(string $eventId): array
{
    $row = DB::connection('enrollment')->table('outbox_messages')->where('event_id', $eventId)->first();

    return $row === null ? [] : (array) $row;
}

it('fails a refused message after one attempt, and keeps the reason and the code', function (): void {
    failWhenListeningFor(REFUSED, CourseNotPublished::for(uuid(3)));
    $refused = queuedMessage(1, REFUSED);

    expect(app(OutboxRelay::class)->relay()->failed)->toBe(1);

    $message = outboxMessage($refused);

    expect($message['status'])->toBe('failed')
        // One attempt: a refusal is final, and the count says how often it was tried
        // before somebody read it, not how long it will keep trying.
        ->and($message['attempts'])->toBe(1)
        ->and($message['last_error'])->toContain('is not published')
        ->and($message['last_error'])->toContain('course_not_published')
        ->and($message['failed_at'])->not->toBeNull();
});

it('never picks a failed message up again', function (): void {
    failWhenListeningFor(REFUSED, CourseNotPublished::for(uuid(3)));
    $refused = queuedMessage(1, REFUSED);

    $relay = app(OutboxRelay::class);
    $relay->relay();

    expect($relay->relay()->dispatched)->toBe(0)
        ->and($relay->relay()->failed)->toBe(0)
        ->and(outboxMessage($refused)['attempts'])->toBe(1);
});

it('publishes the healthy message behind a refused one in the same pass', function (): void {
    failWhenListeningFor(REFUSED, CourseNotPublished::for(uuid(3)));
    $refused = queuedMessage(1, REFUSED);
    $healthy = queuedMessage(2, HEALTHY);

    $report = app(OutboxRelay::class)->relay();

    expect($report->dispatched)->toBe(1)
        ->and($report->failed)->toBe(1)
        // The point of the whole change: one refusing listener used to end the pass, and
        // the row behind it waited for a person who did not know it was there.
        ->and(outboxMessage($healthy)['status'])->toBe('dispatched')
        ->and(outboxMessage($refused)['status'])->toBe('failed');
});

it('retries anything that is not a refusal until the cap, then fails it', function (): void {
    config(['outbox.max_attempts' => 2]);
    failWhenListeningFor(REFUSED, new RuntimeException('the connection dropped'));
    $flaky = queuedMessage(1, REFUSED);

    $relay = app(OutboxRelay::class);

    $relay->relay();

    $message = outboxMessage($flaky);

    expect($message['status'])->toBe('pending')
        ->and($message['attempts'])->toBe(1)
        ->and($message['failed_at'])->toBeNull()
        ->and($message['last_error'])->toContain('the connection dropped');

    $relay->relay();

    $message = outboxMessage($flaky);

    expect($message['status'])->toBe('failed')
        ->and($message['attempts'])->toBe(2)
        ->and($message['last_error'])->toContain('retry_limit')
        ->and($message['failed_at'])->not->toBeNull();
});

it('counts a failure in the relay command instead of printing a bare count', function (): void {
    failWhenListeningFor(REFUSED, CourseNotPublished::for(uuid(3)));
    queuedMessage(1, REFUSED);
    queuedMessage(2, HEALTHY);

    expect(Artisan::call('outbox:relay'))->toBe(0)
        ->and(Artisan::output())->toContain('Published 1 outbox message(s), 1 failed this pass.');
});

it('re-opens one row without touching another, and keeps what it burned', function (): void {
    failWhenListeningFor(REFUSED, CourseNotPublished::for(uuid(3)));
    $first = queuedMessage(1, REFUSED);
    $second = queuedMessage(2, REFUSED);

    $relay = app(OutboxRelay::class);
    $relay->relay();

    // The operator's decision, applied to the row they are looking at.
    expect($relay->reopen(Id::fromString($first)))->toBeTrue()
        ->and(outboxMessage($first)['status'])->toBe('pending')
        ->and(outboxMessage($first)['failed_at'])->toBeNull()
        ->and(outboxMessage($first)['attempts'])->toBe(1)
        ->and(outboxMessage($second)['status'])->toBe('failed');

    // Nothing else moved, and nothing was published inside the click.
    expect(outboxMessage($second)['attempts'])->toBe(1);

    // A dispatched row has nothing left to re-open.
    DB::connection('enrollment')->table('outbox_messages')->where('event_id', $second)->update(['status' => 'dispatched']);

    expect($relay->reopen(Id::fromString($second)))->toBeFalse();
});
