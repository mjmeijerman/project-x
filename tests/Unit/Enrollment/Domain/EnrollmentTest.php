<?php

declare(strict_types=1);

use Credentia\Enrollment\Domain\Enrollment;
use Credentia\Enrollment\Domain\EnrollmentStatus;
use Credentia\Enrollment\Domain\Event\EnrollmentCompleted;
use Credentia\Enrollment\Domain\Event\LearnerEnrolled;
use Credentia\Enrollment\Domain\Event\LessonCompleted;
use Credentia\Enrollment\Domain\Exception\EnrollmentNotActive;
use Credentia\Enrollment\Domain\Exception\EnrollmentNotFound;
use Credentia\Enrollment\Domain\Exception\LessonAlreadyCompleted;
use Credentia\Enrollment\Domain\Exception\LessonNotInCurriculum;
use Credentia\Enrollment\Domain\Exception\PrerequisitesNotMet;
use Credentia\Enrollment\Domain\Prerequisite;
use Credentia\Shared\Domain\Exception\DomainRuleViolation;

/*
 * The aggregate's rules, in pure PHP: no bootstrap, no database, no clock.
 */

it('enrols a learner and records the fact event', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], [], at('2026-01-01 09:00:00'));

    $events = $enrollment->pullEvents();

    expect($enrollment->status())->toBe(EnrollmentStatus::Active)
        ->and($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(LearnerEnrolled::class)
        ->and($enrollment->pullEvents())->toBe([]);
});

it('refuses an enrollment without a single lesson', function (): void {
    expect(fn (): Enrollment => Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [], [], at('2026-01-01 09:00:00')))
        ->toThrow(InvalidArgumentException::class);
});

it('records a completed lesson', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], [], at('2026-01-01 09:00:00'));
    $enrollment->pullEvents();

    $enrollment->completeLesson(uuid(10), at('2026-01-02 10:00:00'));

    $events = $enrollment->pullEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(LessonCompleted::class)
        ->and($enrollment->completedLessonIds())->toHaveCount(1)
        ->and($enrollment->progress()[0]->completedAt())->toEqual(at('2026-01-02 10:00:00'));
});

it('refuses a lesson that is not in the curriculum', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10)], [], at('2026-01-01 09:00:00'));

    expect(fn () => $enrollment->completeLesson(uuid(99), at('2026-01-02 10:00:00')))
        ->toThrow(LessonNotInCurriculum::class);
});

it('refuses the same lesson twice', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], [], at('2026-01-01 09:00:00'));
    $enrollment->completeLesson(uuid(10), at('2026-01-02 10:00:00'));

    expect(fn () => $enrollment->completeLesson(uuid(10), at('2026-01-03 10:00:00')))
        ->toThrow(LessonAlreadyCompleted::class);
});

it('refuses a lesson whose prerequisites are not met', function (): void {
    $prerequisites = [new Prerequisite(uuid(11), [uuid(10)])];
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], $prerequisites, at('2026-01-01 09:00:00'));

    expect(fn () => $enrollment->completeLesson(uuid(11), at('2026-01-02 10:00:00')))
        ->toThrow(PrerequisitesNotMet::class);
});

it('allows a lesson once its prerequisites are complete', function (): void {
    $prerequisites = [new Prerequisite(uuid(11), [uuid(10)])];
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], $prerequisites, at('2026-01-01 09:00:00'));

    $enrollment->completeLesson(uuid(10), at('2026-01-02 10:00:00'));
    $enrollment->completeLesson(uuid(11), at('2026-01-02 11:00:00'));

    expect($enrollment->isCompleted())->toBeTrue();
});

it('completes the enrollment on the last lesson and records both facts', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10)], [], at('2026-01-01 09:00:00'));
    $enrollment->pullEvents();

    $enrollment->completeLesson(uuid(10), at('2026-01-02 10:00:00'));

    $events = $enrollment->pullEvents();
    $completion = $enrollment->completion();

    expect($enrollment->status())->toBe(EnrollmentStatus::Completed)
        ->and($completion)->not->toBeNull()
        ->and($completion?->lessonCount())->toBe(1)
        ->and($completion?->completedAt())->toEqual(at('2026-01-02 10:00:00'))
        ->and($completion?->enrollmentId()->equals(uuid(1)))->toBeTrue()
        ->and($events)->toHaveCount(2)
        ->and($events[0])->toBeInstanceOf(LessonCompleted::class)
        ->and($events[1])->toBeInstanceOf(EnrollmentCompleted::class);
});

it('refuses a lesson in a cancelled enrollment', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10)], [], at('2026-01-01 09:00:00'));
    $enrollment->cancel();

    expect($enrollment->status())->toBe(EnrollmentStatus::Cancelled);

    expect(fn () => $enrollment->completeLesson(uuid(10), at('2026-01-02 10:00:00')))
        ->toThrow(EnrollmentNotActive::class);
});

it('refuses a lesson in a completed enrollment', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10)], [], at('2026-01-01 09:00:00'));
    $enrollment->completeLesson(uuid(10), at('2026-01-02 10:00:00'));

    expect(fn () => $enrollment->completeLesson(uuid(10), at('2026-01-03 10:00:00')))
        ->toThrow(EnrollmentNotActive::class);
});

it('refuses to cancel an enrollment that is not active', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10)], [], at('2026-01-01 09:00:00'));
    $enrollment->cancel();

    expect(fn () => $enrollment->cancel())->toThrow(EnrollmentNotActive::class);
});

it('names every rule violation with an error code', function (): void {
    $violations = [
        EnrollmentNotActive::for(uuid(1), EnrollmentStatus::Cancelled),
        LessonNotInCurriculum::for(uuid(1), uuid(10)),
        LessonAlreadyCompleted::for(uuid(1), uuid(10)),
        PrerequisitesNotMet::for(uuid(1), uuid(10)),
    ];

    expect($violations)->each->toBeInstanceOf(DomainRuleViolation::class);

    expect(array_map(static fn (DomainRuleViolation $violation): string => $violation->errorCode(), $violations))
        ->toBe([
            'enrollment_not_active',
            'lesson_not_in_curriculum',
            'lesson_already_completed',
            'prerequisites_not_met',
        ]);

    expect($violations[1]->getMessage())->toContain(uuid(1)->toString())
        ->and($violations[0]->getMessage())->toContain('cancelled');
});

it('says which enrollment does not exist', function (): void {
    expect(EnrollmentNotFound::withId(uuid(1))->getMessage())->toContain(uuid(1)->toString());
});

it('exposes what it was enrolled with', function (): void {
    $prerequisites = [new Prerequisite(uuid(11), [uuid(10)])];
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], $prerequisites, at('2026-01-01 09:00:00'));

    expect($enrollment->id()->equals(uuid(1)))->toBeTrue()
        ->and($enrollment->learnerId()->equals(uuid(2)))->toBeTrue()
        ->and($enrollment->courseId()->equals(uuid(3)))->toBeTrue()
        ->and($enrollment->enrolledAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($enrollment->curriculum())->toHaveCount(2)
        ->and($enrollment->prerequisites())->toHaveCount(1)
        ->and($enrollment->completion())->toBeNull()
        ->and($enrollment->progress())->toBe([]);
});

it('restores an enrollment from storage without recording anything', function (): void {
    $enrollment = Enrollment::reconstitute(
        uuid(1),
        uuid(2),
        learnerName(),
        uuid(3),
        [uuid(10)],
        [],
        at('2026-01-01 09:00:00'),
        EnrollmentStatus::Active,
        [],
        null,
    );

    expect($enrollment->pullEvents())->toBe([])
        ->and($enrollment->status())->toBe(EnrollmentStatus::Active);
});
