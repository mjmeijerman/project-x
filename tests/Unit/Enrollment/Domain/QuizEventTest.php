<?php

declare(strict_types=1);

use Vakproef\Enrollment\Domain\Event\QuizAttempted;
use Vakproef\Enrollment\Domain\Event\QuizAttemptRequested;

/*
 * A learner's answers and the score that came out of them travel to the next context as
 * events, so both payloads are pinned here rather than inferred from a handler.
 */

it('describes a quiz attempt request with the answers as they were given', function (): void {
    $event = new QuizAttemptRequested(
        uuid(90),
        at('2026-01-01 09:00:00'),
        uuid(1),
        'lesson',
        uuid(10),
        [uuid(5)->toString() => uuid(20)->toString()],
    );

    expect($event->eventName())->toBe('enrollment.quiz_attempt_requested')
        ->and($event->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($event->enrollmentId()->equals(uuid(1)))->toBeTrue()
        ->and($event->ownerType())->toBe('lesson')
        ->and($event->ownerId()->equals(uuid(10)))->toBeTrue()
        ->and($event->answers())->toBe([uuid(5)->toString() => uuid(20)->toString()])
        ->and($event->payload())->toBe([
            'enrollment_id' => uuid(1)->toString(),
            'owner_type' => 'lesson',
            'owner_id' => uuid(10)->toString(),
            'answers' => [uuid(5)->toString() => uuid(20)->toString()],
            'occurred_at' => '2026-01-01T09:00:00+00:00',
        ]);
});

it('describes an attempt as a fact, with its score and its verdict', function (): void {
    $event = new QuizAttempted(
        uuid(91),
        at('2026-01-01 09:05:00'),
        uuid(1),
        'course',
        uuid(3),
        7_500,
        true,
    );

    expect($event->eventName())->toBe('enrollment.quiz_attempted')
        ->and($event->eventId()->equals(uuid(91)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-01-01 09:05:00'))
        ->and($event->enrollmentId()->equals(uuid(1)))->toBeTrue()
        ->and($event->ownerType())->toBe('course')
        ->and($event->ownerId()->equals(uuid(3)))->toBeTrue()
        ->and($event->scoreBasisPoints())->toBe(7_500)
        ->and($event->passed())->toBeTrue()
        ->and($event->payload())->toBe([
            'enrollment_id' => uuid(1)->toString(),
            'owner_type' => 'course',
            'owner_id' => uuid(3)->toString(),
            'score_basis_points' => 7_500,
            'passed' => true,
            'occurred_at' => '2026-01-01T09:05:00+00:00',
        ]);
});
