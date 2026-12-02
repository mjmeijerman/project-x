<?php

declare(strict_types=1);

use Credentia\Catalog\Domain\Curriculum;
use Credentia\Catalog\Domain\Exception\InvalidCurriculum;
use Credentia\Catalog\Domain\Exception\InvalidLessonTitle;
use Credentia\Catalog\Domain\Exception\InvalidPrerequisite;
use Credentia\Catalog\Domain\Exception\LessonAlreadyInCourse;
use Credentia\Catalog\Domain\Exception\LessonNotInCourse;
use Credentia\Catalog\Domain\Exception\PrerequisiteWouldBreak;
use Credentia\Catalog\Domain\Lesson;
use Credentia\Catalog\Domain\Prerequisite;

/*
 * The curriculum keeps itself readable: contiguous positions, unique lessons, and
 * prerequisites that name lessons that exist. Everything else is refused here.
 */

it('starts empty', function (): void {
    $curriculum = Curriculum::none();

    expect($curriculum->isEmpty())->toBeTrue()
        ->and($curriculum->count())->toBe(0)
        ->and($curriculum->lessons())->toBe([])
        ->and($curriculum->prerequisites())->toBe([]);
});

it('numbers lessons from one as they are added', function (): void {
    $curriculum = Curriculum::none()
        ->withLesson(uuid(10), 'First')
        ->withLesson(uuid(11), 'Second');

    expect($curriculum->isEmpty())->toBeFalse()
        ->and($curriculum->count())->toBe(2)
        ->and($curriculum->lessons()[0]->position())->toBe(1)
        ->and($curriculum->lessons()[1]->position())->toBe(2)
        ->and($curriculum->hasLesson(uuid(11)))->toBeTrue()
        ->and($curriculum->hasLesson(uuid(99)))->toBeFalse();
});

it('refuses the same lesson twice', function (): void {
    expect(fn (): Curriculum => Curriculum::none()->withLesson(uuid(10), 'First')->withLesson(uuid(10), 'Again'))
        ->toThrow(LessonAlreadyInCourse::class);
});

it('refuses a lesson without a title', function (): void {
    expect(fn (): Curriculum => Curriculum::none()->withLesson(uuid(10), '   '))
        ->toThrow(InvalidLessonTitle::class);
});

it('renames a lesson and keeps its identity', function (): void {
    $curriculum = Curriculum::none()->withLesson(uuid(10), 'First')->withRenamedLesson(uuid(10), 'Better first');

    expect($curriculum->lessons()[0]->title())->toBe('Better first')
        ->and($curriculum->lessons()[0]->id()->equals(uuid(10)))->toBeTrue();
});

it('refuses to rename a lesson that is not in the curriculum', function (): void {
    expect(fn (): Curriculum => Curriculum::none()->withRenamedLesson(uuid(10), 'Nope'))
        ->toThrow(LessonNotInCourse::class);
});

it('closes the gap when a middle lesson is removed', function (): void {
    $curriculum = Curriculum::none()
        ->withLesson(uuid(10), 'First')
        ->withLesson(uuid(11), 'Second')
        ->withLesson(uuid(12), 'Third')
        ->withoutLesson(uuid(11));

    expect($curriculum->count())->toBe(2)
        ->and($curriculum->lessons()[0]->position())->toBe(1)
        ->and($curriculum->lessons()[1]->id()->equals(uuid(12)))->toBeTrue()
        ->and($curriculum->lessons()[1]->position())->toBe(2);
});

it('leaves the earlier positions untouched when the last lesson goes', function (): void {
    $curriculum = Curriculum::none()
        ->withLesson(uuid(10), 'First')
        ->withLesson(uuid(11), 'Second')
        ->withoutLesson(uuid(11));

    expect($curriculum->count())->toBe(1)
        ->and($curriculum->lessons()[0]->position())->toBe(1);
});

it('refuses to remove a lesson that is not there', function (): void {
    expect(fn (): Curriculum => Curriculum::none()->withoutLesson(uuid(10)))
        ->toThrow(LessonNotInCourse::class);
});

it('drops the prerequisites that belonged to a removed lesson', function (): void {
    $curriculum = Curriculum::none()
        ->withLesson(uuid(10), 'First')
        ->withLesson(uuid(11), 'Second')
        ->withPrerequisite(uuid(11), uuid(10))
        ->withoutLesson(uuid(11));

    expect($curriculum->prerequisites())->toBe([]);
});

it('refuses to remove a lesson another lesson requires', function (): void {
    $curriculum = Curriculum::none()
        ->withLesson(uuid(10), 'First')
        ->withLesson(uuid(11), 'Second')
        ->withPrerequisite(uuid(11), uuid(10));

    expect($curriculum->isRequiredByAnotherLesson(uuid(10)))->toBeTrue()
        ->and(fn (): Curriculum => $curriculum->withoutLesson(uuid(10)))
        ->toThrow(PrerequisiteWouldBreak::class);
});

it('keeps the prerequisites of the lessons that stay', function (): void {
    $curriculum = Curriculum::none()
        ->withLesson(uuid(10), 'First')
        ->withLesson(uuid(11), 'Second')
        ->withLesson(uuid(12), 'Third')
        ->withPrerequisite(uuid(12), uuid(10))
        ->withoutLesson(uuid(11));

    expect($curriculum->prerequisites())->toHaveCount(1)
        ->and($curriculum->prerequisites()[0]->isFor(uuid(12)))->toBeTrue()
        ->and($curriculum->prerequisites()[0]->requiredLessons()[0]->equals(uuid(10)))->toBeTrue();
});

it('keeps the prerequisites of other lessons when it adds one', function (): void {
    $curriculum = Curriculum::none()
        ->withLesson(uuid(10), 'First')
        ->withLesson(uuid(11), 'Second')
        ->withLesson(uuid(12), 'Third')
        ->withPrerequisite(uuid(12), uuid(10))
        ->withPrerequisite(uuid(11), uuid(10));

    expect($curriculum->prerequisites())->toHaveCount(2)
        ->and($curriculum->isRequiredByAnotherLesson(uuid(10)))->toBeTrue();
});

it('merges a second prerequisite for the same lesson', function (): void {
    $curriculum = Curriculum::none()
        ->withLesson(uuid(10), 'First')
        ->withLesson(uuid(11), 'Second')
        ->withLesson(uuid(12), 'Third')
        ->withPrerequisite(uuid(12), uuid(10))
        ->withPrerequisite(uuid(12), uuid(11));

    expect($curriculum->prerequisites())->toHaveCount(1)
        ->and($curriculum->prerequisites()[0]->requiredLessons())->toHaveCount(2)
        ->and($curriculum->isRequiredByAnotherLesson(uuid(10)))->toBeTrue();
});

it('refuses the same prerequisite twice', function (): void {
    $curriculum = Curriculum::none()
        ->withLesson(uuid(10), 'First')
        ->withLesson(uuid(11), 'Second')
        ->withPrerequisite(uuid(11), uuid(10));

    expect(fn (): Curriculum => $curriculum->withPrerequisite(uuid(11), uuid(10)))
        ->toThrow(InvalidPrerequisite::class);
});

it('refuses a prerequisite for a lesson that is not in the curriculum', function (): void {
    $curriculum = Curriculum::none()->withLesson(uuid(10), 'First');

    expect(fn (): Curriculum => $curriculum->withPrerequisite(uuid(99), uuid(10)))
        ->toThrow(LessonNotInCourse::class);

    expect(fn (): Curriculum => $curriculum->withPrerequisite(uuid(10), uuid(99)))
        ->toThrow(LessonNotInCourse::class);
});

it('refuses a lesson that requires itself', function (): void {
    $curriculum = Curriculum::none()->withLesson(uuid(10), 'First');

    expect(fn (): Curriculum => $curriculum->withPrerequisite(uuid(10), uuid(10)))
        ->toThrow(InvalidPrerequisite::class);
});

it('refuses a curriculum with a gap in the positions', function (): void {
    expect(fn (): Curriculum => Curriculum::of([new Lesson(uuid(10), 'First', 1), new Lesson(uuid(11), 'Third', 3)]))
        ->toThrow(InvalidCurriculum::class);
});

it('refuses a curriculum with the same lesson twice', function (): void {
    expect(fn (): Curriculum => Curriculum::of([new Lesson(uuid(10), 'First', 1), new Lesson(uuid(10), 'Again', 2)]))
        ->toThrow(InvalidCurriculum::class);
});

it('refuses a position below one', function (): void {
    expect(fn (): Lesson => new Lesson(uuid(10), 'First', 0))
        ->toThrow(InvalidCurriculum::class);
});

it('refuses a prerequisite that names a missing lesson', function (): void {
    expect(fn (): Curriculum => Curriculum::of(
        [new Lesson(uuid(10), 'First', 1)],
        [new Prerequisite(uuid(99), [uuid(10)])],
    ))->toThrow(InvalidCurriculum::class);

    expect(fn (): Curriculum => Curriculum::of(
        [new Lesson(uuid(10), 'First', 1)],
        [new Prerequisite(uuid(10), [uuid(99)])],
    ))->toThrow(InvalidCurriculum::class);
});

it('refuses a prerequisite with no required lesson', function (): void {
    expect(fn (): Prerequisite => new Prerequisite(uuid(10), []))
        ->toThrow(InvalidPrerequisite::class);
});

it('refuses a prerequisite that requires its own lesson', function (): void {
    expect(fn (): Prerequisite => new Prerequisite(uuid(10), [uuid(10)]))
        ->toThrow(InvalidPrerequisite::class);
});

it('compares two prerequisites by the lesson they belong to', function (): void {
    $first = new Prerequisite(uuid(10), [uuid(11)]);
    $second = new Prerequisite(uuid(11), [uuid(12)]);

    expect($first->isFor(uuid(10)))->toBeTrue()
        ->and($second->isFor(uuid(10)))->toBeFalse()
        ->and($first->requires(uuid(11)))->toBeTrue()
        ->and($first->requires(uuid(12)))->toBeFalse()
        ->and($first->lessonId()->equals(uuid(10)))->toBeTrue();
});
