<?php

declare(strict_types=1);

use Credentia\Enrollment\Domain\Event\EnrollmentCompleted;
use Credentia\Enrollment\Domain\Event\EnrollmentRequested;
use Credentia\Enrollment\Domain\Event\LearnerEnrolled;
use Credentia\Enrollment\Domain\Event\LessonCompleted;
use Credentia\Enrollment\Domain\Event\LessonCompletionRequested;
use Credentia\Enrollment\Domain\Prerequisite;
use Credentia\Shared\Domain\Event\RehydratedEvent;

/*
 * Events are the public API of the context here; a rename or a dropped payload key
 * breaks a consumer in another context, so all of it is pinned.
 */

it('describes an enrollment request as an intent event', function (): void {
    $event = new EnrollmentRequested(
        uuid(90),
        at('2026-01-01 09:00:00'),
        uuid(1),
        uuid(2),
        uuid(3),
        [uuid(10), uuid(11)],
        [new Prerequisite(uuid(11), [uuid(10)])],
    );

    expect($event->eventName())->toBe('enrollment.enrollment_requested')
        ->and($event->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($event->enrollmentId()->equals(uuid(1)))->toBeTrue()
        ->and($event->learnerId()->equals(uuid(2)))->toBeTrue()
        ->and($event->courseId()->equals(uuid(3)))->toBeTrue()
        ->and($event->curriculum())->toHaveCount(2)
        ->and($event->prerequisites())->toHaveCount(1)
        ->and($event->payload())->toMatchArray([
            'enrollment_id' => uuid(1)->toString(),
            'learner_id' => uuid(2)->toString(),
            'course_id' => uuid(3)->toString(),
            'curriculum' => [uuid(10)->toString(), uuid(11)->toString()],
            'prerequisites' => [[
                'lesson_id' => uuid(11)->toString(),
                'required_lesson_ids' => [uuid(10)->toString()],
            ]],
            'occurred_at' => '2026-01-01T09:00:00+00:00',
        ]);
});

it('describes a lesson completion request as an intent event', function (): void {
    $event = new LessonCompletionRequested(uuid(90), at('2026-01-01 09:00:00'), uuid(1), uuid(10));

    expect($event->eventName())->toBe('enrollment.lesson_completion_requested')
        ->and($event->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($event->enrollmentId()->equals(uuid(1)))->toBeTrue()
        ->and($event->lessonId()->equals(uuid(10)))->toBeTrue()
        ->and($event->payload())->toMatchArray([
            'enrollment_id' => uuid(1)->toString(),
            'lesson_id' => uuid(10)->toString(),
            'occurred_at' => '2026-01-01T09:00:00+00:00',
        ]);
});

it('describes the learner enrolled fact', function (): void {
    $event = new LearnerEnrolled(uuid(90), at('2026-01-01 09:00:00'), uuid(1), uuid(2), uuid(3), 2);

    expect($event->eventName())->toBe('enrollment.learner_enrolled')
        ->and($event->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($event->enrollmentId()->equals(uuid(1)))->toBeTrue()
        ->and($event->learnerId()->equals(uuid(2)))->toBeTrue()
        ->and($event->courseId()->equals(uuid(3)))->toBeTrue()
        ->and($event->lessonCount())->toBe(2)
        ->and($event->payload())->toMatchArray([
            'enrollment_id' => uuid(1)->toString(),
            'learner_id' => uuid(2)->toString(),
            'course_id' => uuid(3)->toString(),
            'lesson_count' => 2,
            'occurred_at' => '2026-01-01T09:00:00+00:00',
        ]);
});

it('describes the lesson completed fact', function (): void {
    $event = new LessonCompleted(uuid(90), at('2026-01-01 09:00:00'), uuid(1), uuid(10));

    expect($event->eventName())->toBe('enrollment.lesson_completed')
        ->and($event->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($event->enrollmentId()->equals(uuid(1)))->toBeTrue()
        ->and($event->lessonId()->equals(uuid(10)))->toBeTrue()
        ->and($event->payload())->toMatchArray([
            'enrollment_id' => uuid(1)->toString(),
            'lesson_id' => uuid(10)->toString(),
            'occurred_at' => '2026-01-01T09:00:00+00:00',
        ]);
});

it('describes the enrollment completed fact', function (): void {
    $event = new EnrollmentCompleted(uuid(90), at('2026-01-01 09:00:00'), uuid(1), uuid(2));

    expect($event->eventName())->toBe('enrollment.enrollment_completed')
        ->and($event->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($event->enrollmentId()->equals(uuid(1)))->toBeTrue()
        ->and($event->learnerId()->equals(uuid(2)))->toBeTrue()
        ->and($event->payload())->toMatchArray([
            'enrollment_id' => uuid(1)->toString(),
            'learner_id' => uuid(2)->toString(),
            'occurred_at' => '2026-01-01T09:00:00+00:00',
        ]);
});

it('rehydrates an event that already left its context', function (): void {
    $event = new RehydratedEvent(uuid(90), at('2026-01-01 09:00:00'), 'enrollment.learner_enrolled', ['enrollment_id' => uuid(1)->toString()]);

    expect($event->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($event->eventName())->toBe('enrollment.learner_enrolled')
        ->and($event->payload())->toBe(['enrollment_id' => uuid(1)->toString()]);
});
