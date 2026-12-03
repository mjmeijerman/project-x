<?php

declare(strict_types=1);

use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentStatus;
use Vakproef\Enrollment\Domain\Event\EnrollmentWithdrawalRequested;
use Vakproef\Enrollment\Domain\Event\EnrollmentWithdrawn;
use Vakproef\Enrollment\Domain\Exception\EnrollmentNotActive;

/*
 * Withdrawal is the learner's own action, so the aggregate records it and the intent
 * event is what the shell dispatches. Both payloads are pinned here: a consumer builds
 * on them, and a rename would be a silent break.
 */

it('withdraws an active enrollment and records the fact', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10)], [], at('2026-01-01 09:00:00'));
    $enrollment->pullEvents();

    $enrollment->withdraw(at('2026-01-02 09:00:00'));

    $events = $enrollment->pullEvents();

    expect($enrollment->status())->toBe(EnrollmentStatus::Withdrawn)
        ->and($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(EnrollmentWithdrawn::class);

    /** @var EnrollmentWithdrawn $fact */
    $fact = $events[0];

    expect($fact->eventName())->toBe('enrollment.withdrawn')
        ->and($fact->enrollmentId()->equals(uuid(1)))->toBeTrue()
        ->and($fact->learnerId()->equals(uuid(2)))->toBeTrue()
        ->and($fact->courseId()->equals(uuid(3)))->toBeTrue()
        ->and($fact->occurredAt())->toEqual(at('2026-01-02 09:00:00'))
        ->and($fact->payload())->toBe([
            'enrollment_id' => uuid(1)->toString(),
            'learner_id' => uuid(2)->toString(),
            'course_id' => uuid(3)->toString(),
            'occurred_at' => '2026-01-02T09:00:00+00:00',
        ]);
});

it('refuses to withdraw an enrollment that is not active', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10)], [], at('2026-01-01 09:00:00'));
    $enrollment->cancel();
    $enrollment->pullEvents();

    expect(fn () => $enrollment->withdraw(at('2026-01-02 09:00:00')))
        ->toThrow(EnrollmentNotActive::class);
});

it('describes the intent to withdraw', function (): void {
    $event = new EnrollmentWithdrawalRequested(uuid(90), at('2026-01-02 09:00:00'), uuid(1));

    expect($event->eventName())->toBe('enrollment.withdrawal_requested')
        ->and($event->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-01-02 09:00:00'))
        ->and($event->enrollmentId()->equals(uuid(1)))->toBeTrue()
        ->and($event->payload())->toBe([
            'enrollment_id' => uuid(1)->toString(),
            'occurred_at' => '2026-01-02T09:00:00+00:00',
        ]);
});
