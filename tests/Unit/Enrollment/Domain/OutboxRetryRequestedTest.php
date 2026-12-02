<?php

declare(strict_types=1);

use Credentia\Enrollment\Domain\Event\OutboxRetryRequested;

/*
 * The admin's retry is an intent event like any other: it names the message to
 * publish again, and it carries nothing else. Pinned here because the listener in
 * the same context reads exactly these fields.
 */
it('describes an outbox retry as an intent event', function (): void {
    $event = new OutboxRetryRequested(
        uuid(91),
        at('2026-01-01 10:00:00'),
        uuid(7),
    );

    expect($event->eventName())->toBe('enrollment.outbox_retry_requested')
        ->and($event->eventId()->equals(uuid(91)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-01-01 10:00:00'))
        ->and($event->messageEventId()->equals(uuid(7)))->toBeTrue()
        ->and($event->payload())->toBe([
            'message_event_id' => uuid(7)->toString(),
            'occurred_at' => '2026-01-01T10:00:00+00:00',
        ]);
});
