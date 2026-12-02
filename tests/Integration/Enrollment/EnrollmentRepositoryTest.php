<?php

declare(strict_types=1);

use Credentia\Enrollment\Domain\Enrollment;
use Credentia\Enrollment\Domain\EnrollmentRepository;
use Credentia\Enrollment\Domain\EnrollmentStatus;
use Credentia\Enrollment\Domain\Prerequisite;
use Credentia\Shared\Domain\Id;

/*
 * Real MariaDB, the context's own schema: what the aggregate looks like after a
 * round trip through the mapper.
 */

beforeEach(function (): void {
    emptyEnrollmentSchema();
});

it('stores and restores an enrollment with its progress', function (): void {
    $repository = app(EnrollmentRepository::class);

    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], [new Prerequisite(uuid(11), [uuid(10)])], at('2026-01-01 09:00:00'));
    $enrollment->completeLesson(uuid(10), at('2026-01-02 10:00:00'));
    $enrollment->pullEvents();

    $repository->save($enrollment);

    $restored = $repository->get(uuid(1));

    expect($restored)->not->toBeNull()
        ->and($restored?->status())->toBe(EnrollmentStatus::Active)
        ->and($restored?->completedLessonIds())->toHaveCount(1)
        ->and($restored?->completedLessonIds()[0]->equals(uuid(10)))->toBeTrue()
        ->and($restored?->curriculum())->toHaveCount(2)
        ->and($restored?->prerequisites())->toHaveCount(1)
        ->and($restored?->prerequisites()[0]->requiredLessons()[0]->equals(uuid(10)))->toBeTrue()
        ->and($restored?->enrolledAt())->toEqual(at('2026-01-01 09:00:00'));
});

it('restores a completed enrollment with its completion record', function (): void {
    $repository = app(EnrollmentRepository::class);

    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10)], [], at('2026-01-01 09:00:00'));
    $enrollment->completeLesson(uuid(10), at('2026-01-02 10:00:00'));
    $enrollment->pullEvents();

    $repository->save($enrollment);

    $restored = $repository->get(uuid(1));

    expect($restored?->isCompleted())->toBeTrue()
        ->and($restored?->completion()?->lessonCount())->toBe(1)
        ->and($restored?->completion()?->completedAt())->toEqual(at('2026-01-02 10:00:00'));
});

it('saves twice without doubling the progress rows', function (): void {
    $repository = app(EnrollmentRepository::class);

    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10)], [], at('2026-01-01 09:00:00'));
    $repository->save($enrollment);
    $enrollment->completeLesson(uuid(10), at('2026-01-02 10:00:00'));
    $repository->save($enrollment);
    $repository->save($enrollment);

    expect($repository->get(uuid(1))?->progress())->toHaveCount(1);
});

it('finds nothing for an enrollment that was never stored', function (): void {
    expect(app(EnrollmentRepository::class)->get(Id::fromString(uuid(999)->toString())))->toBeNull();
});
