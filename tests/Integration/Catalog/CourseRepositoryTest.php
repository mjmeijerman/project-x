<?php

declare(strict_types=1);

use Credentia\Catalog\Domain\Course;
use Credentia\Catalog\Domain\CourseCode;
use Credentia\Catalog\Domain\CourseRepository;
use Credentia\Catalog\Domain\CourseStatus;
use Illuminate\Database\UniqueConstraintViolationException;

/*
 * Real MariaDB, the context's own schema: what the aggregate looks like after a
 * round trip through the mapper, lessons and prerequisites included.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
});

it('stores and restores a draft with its curriculum', function (): void {
    $repository = app(CourseRepository::class);

    $course = Course::draft(uuid(1), new CourseCode('BLS-2026'), 'Basic life support', at('2026-01-01 09:00:00'));
    $course->addLesson(uuid(10), 'Hands only', at('2026-01-01 10:00:00'));
    $course->addLesson(uuid(11), 'Two rescuers', at('2026-01-01 11:00:00'));
    $course->declarePrerequisite(uuid(11), uuid(10));
    $course->pullEvents();

    $repository->save($course);

    $restored = $repository->get(uuid(1));

    expect($restored)->not->toBeNull()
        ->and($restored?->status())->toBe(CourseStatus::Draft)
        ->and($restored?->title())->toBe('Basic life support')
        ->and($restored?->code()->toString())->toBe('BLS-2026')
        ->and($restored?->version())->toBe(3)
        ->and($restored?->createdAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($restored?->curriculum()->count())->toBe(2)
        ->and($restored?->curriculum()->lessons()[1]->title())->toBe('Two rescuers')
        ->and($restored?->curriculum()->lessons()[1]->position())->toBe(2)
        ->and($restored?->curriculum()->prerequisites())->toHaveCount(1)
        ->and($restored?->curriculum()->prerequisites()[0]->requiredLessons()[0]->equals(uuid(10)))->toBeTrue();
});

it('restores a published course with its publication moment', function (): void {
    $repository = app(CourseRepository::class);

    $course = Course::draft(uuid(1), new CourseCode('BLS'), 'Basic life support', at('2026-01-01 09:00:00'));
    $course->addLesson(uuid(10), 'Hands only', at('2026-01-01 10:00:00'));
    $course->publish(at('2026-01-02 09:00:00'));
    $course->pullEvents();

    $repository->save($course);

    $restored = $repository->get(uuid(1));

    expect($restored?->status())->toBe(CourseStatus::Published)
        ->and($restored?->publishedAt())->toEqual(at('2026-01-02 09:00:00'))
        ->and($restored?->archivedAt())->toBeNull();
});

it('saves twice without doubling the lessons or prerequisites', function (): void {
    $repository = app(CourseRepository::class);

    $course = Course::draft(uuid(1), new CourseCode('BLS'), 'Basic life support', at('2026-01-01 09:00:00'));
    $course->addLesson(uuid(10), 'Hands only', at('2026-01-01 10:00:00'));
    $course->addLesson(uuid(11), 'Two rescuers', at('2026-01-01 11:00:00'));
    $course->declarePrerequisite(uuid(11), uuid(10));

    $repository->save($course);

    expect($repository->get(uuid(1))?->curriculum()->count())->toBe(2)
        ->and($repository->get(uuid(1))?->curriculum()->prerequisites())->toHaveCount(1);

    $course->removeLesson(uuid(11));
    $repository->save($course);

    expect($repository->get(uuid(1))?->curriculum()->count())->toBe(1);

    $course->addLesson(uuid(12), 'Recovery position', at('2026-01-01 12:00:00'));
    $repository->save($course);

    $restored = $repository->get(uuid(1));

    expect($restored?->curriculum()->count())->toBe(2)
        ->and($restored?->curriculum()->prerequisites())->toBe([])
        ->and($restored?->curriculum()->lessons()[1]->position())->toBe(2)
        ->and($restored?->curriculum()->lessons()[1]->id()->equals(uuid(12)))->toBeTrue();
});

it('answers nothing for a course that does not exist', function (): void {
    expect(app(CourseRepository::class)->get(uuid(99)))->toBeNull();
});

it('refuses a code another course already uses', function (): void {
    $repository = app(CourseRepository::class);

    $first = Course::draft(uuid(1), new CourseCode('BLS'), 'Basic life support', at('2026-01-01 09:00:00'));
    $second = Course::draft(uuid(2), new CourseCode('bls'), 'Basic life support again', at('2026-01-01 09:00:00'));

    $repository->save($first);

    expect(fn () => $repository->save($second))->toThrow(UniqueConstraintViolationException::class);
});
