<?php

declare(strict_types=1);

use Credentia\Catalog\Domain\Course;
use Credentia\Catalog\Domain\CourseCode;
use Credentia\Catalog\Domain\CourseStatus;
use Credentia\Catalog\Domain\Curriculum;
use Credentia\Catalog\Domain\Event\CourseArchived;
use Credentia\Catalog\Domain\Event\CourseDrafted;
use Credentia\Catalog\Domain\Event\CoursePublished;
use Credentia\Catalog\Domain\Event\LessonAdded;
use Credentia\Catalog\Domain\Exception\ArchivedCourseCannotBeEdited;
use Credentia\Catalog\Domain\Exception\CourseAlreadyArchived;
use Credentia\Catalog\Domain\Exception\CourseAlreadyPublished;
use Credentia\Catalog\Domain\Exception\CourseCannotBePublishedWithoutLessons;
use Credentia\Catalog\Domain\Exception\InvalidCourseCode;
use Credentia\Catalog\Domain\Exception\InvalidCourseTitle;
use Credentia\Catalog\Domain\Exception\LessonNotInCourse;
use Credentia\Catalog\Domain\Exception\PrerequisiteWouldBreak;
use Credentia\Catalog\Domain\Exception\PublishedCourseCannotBeEdited;
use Credentia\Catalog\Domain\Lesson;
use Credentia\Shared\Domain\Exception\DomainRuleViolation;

/*
 * The aggregate's rules, in pure PHP: no bootstrap, no database, no clock.
 */

function drafted(): Course
{
    return Course::draft(uuid(1), new CourseCode('bls-2026'), 'Basic life support', at('2026-01-01 09:00:00'));
}

it('drafts a course and records the fact event', function (): void {
    $course = drafted();
    $events = $course->pullEvents();

    expect($course->status())->toBe(CourseStatus::Draft)
        ->and($course->status()->isDraft())->toBeTrue()
        ->and($course->code()->toString())->toBe('BLS-2026')
        ->and($course->code()->equals(new CourseCode('bls-2026')))->toBeTrue()
        ->and((string) $course->code())->toBe('BLS-2026')
        ->and($course->title())->toBe('Basic life support')
        ->and($course->version())->toBe(1)
        ->and($course->curriculum()->isEmpty())->toBeTrue()
        ->and($course->publishedAt())->toBeNull()
        ->and($course->archivedAt())->toBeNull()
        ->and($course->createdAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(CourseDrafted::class)
        ->and($course->pullEvents())->toBe([]);
});

it('refuses a course without a title', function (): void {
    expect(fn (): Course => Course::draft(uuid(1), new CourseCode('BLS'), '  ', at('2026-01-01 09:00:00')))
        ->toThrow(InvalidCourseTitle::class);
});

it('refuses a code that is not a code', function (string $code): void {
    expect(fn (): Course => Course::draft(uuid(1), new CourseCode($code), 'Title', at('2026-01-01 09:00:00')))
        ->toThrow(InvalidCourseCode::class);
})->with(['!!!', 'a', 'with space', str_repeat('A', 33)]);

it('refuses to publish a course without a lesson', function (): void {
    $course = drafted();

    expect(fn () => $course->publish(at('2026-01-02 09:00:00')))
        ->toThrow(CourseCannotBePublishedWithoutLessons::class)
        ->and($course->status())->toBe(CourseStatus::Draft);
});

it('publishes a course and records the fact event with the whole curriculum', function (): void {
    $course = drafted();
    $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
    $course->pullEvents();

    $course->publish(at('2026-01-02 09:00:00'));

    $events = $course->pullEvents();

    expect($course->status())->toBe(CourseStatus::Published)
        ->and($course->status()->isPublished())->toBeTrue()
        ->and($course->publishedAt())->toEqual(at('2026-01-02 09:00:00'))
        ->and($course->version())->toBe(3)
        ->and($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(CoursePublished::class);
});

it('refuses to publish twice', function (): void {
    $course = drafted();
    $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
    $course->publish(at('2026-01-02 09:00:00'));

    expect(fn () => $course->publish(at('2026-01-03 09:00:00')))
        ->toThrow(CourseAlreadyPublished::class);
});

it('extends a published course', function (): void {
    $course = drafted();
    $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
    $course->publish(at('2026-01-02 09:00:00'));
    $course->pullEvents();

    $course->addLesson(uuid(11), 'Second', at('2026-01-03 10:00:00'));

    $events = $course->pullEvents();

    expect($course->curriculum()->count())->toBe(2)
        ->and($course->status())->toBe(CourseStatus::Published)
        ->and($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(LessonAdded::class);
});

it('renames a lesson in a draft without recording an event', function (): void {
    $course = drafted();
    $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
    $course->pullEvents();

    $course->renameLesson(uuid(10), 'Better first', at('2026-01-02 10:00:00'));

    expect($course->curriculum()->lessons()[0]->title())->toBe('Better first')
        ->and($course->version())->toBe(2)
        ->and($course->pullEvents())->toBe([]);
});

it('renames a lesson in a published course and tells the consumers', function (): void {
    $course = drafted();
    $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
    $course->publish(at('2026-01-02 09:00:00'));
    $course->pullEvents();

    $course->renameLesson(uuid(10), 'Better first', at('2026-01-03 10:00:00'));

    $events = $course->pullEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(LessonAdded::class)
        ->and($course->version())->toBe(4);
});

it('refuses to rename a lesson the course does not have', function (): void {
    $course = drafted();

    expect(fn () => $course->renameLesson(uuid(99), 'Nope', at('2026-01-02 10:00:00')))
        ->toThrow(LessonNotInCourse::class);
});

it('removes a lesson from a draft and closes the gap', function (): void {
    $course = drafted();
    $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
    $course->addLesson(uuid(11), 'Second', at('2026-01-01 11:00:00'));

    $course->removeLesson(uuid(10));

    expect($course->curriculum()->count())->toBe(1)
        ->and($course->curriculum()->lessons()[0]->position())->toBe(1)
        ->and($course->curriculum()->lessons()[0]->id()->equals(uuid(11)))->toBeTrue();
});

it('refuses to remove a lesson from a published course', function (): void {
    $course = drafted();
    $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
    $course->publish(at('2026-01-02 09:00:00'));

    expect(fn () => $course->removeLesson(uuid(10)))
        ->toThrow(PublishedCourseCannotBeEdited::class);
});

it('declares a prerequisite in a draft', function (): void {
    $course = drafted();
    $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
    $course->addLesson(uuid(11), 'Second', at('2026-01-01 11:00:00'));

    $course->declarePrerequisite(uuid(11), uuid(10));

    expect($course->curriculum()->prerequisites())->toHaveCount(1)
        ->and($course->curriculum()->isRequiredByAnotherLesson(uuid(10)))->toBeTrue();
});

it('refuses to remove a lesson a prerequisite still needs', function (): void {
    $course = drafted();
    $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
    $course->addLesson(uuid(11), 'Second', at('2026-01-01 11:00:00'));
    $course->declarePrerequisite(uuid(11), uuid(10));

    expect(fn () => $course->removeLesson(uuid(10)))
        ->toThrow(PrerequisiteWouldBreak::class);
});

it('freezes a course when it is archived', function (): void {
    $course = drafted();
    $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
    $course->publish(at('2026-01-02 09:00:00'));
    $course->pullEvents();

    $course->archive(at('2026-02-01 09:00:00'));

    $events = $course->pullEvents();

    expect($course->status())->toBe(CourseStatus::Archived)
        ->and($course->status()->isArchived())->toBeTrue()
        ->and($course->archivedAt())->toEqual(at('2026-02-01 09:00:00'))
        ->and($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(CourseArchived::class);
});

it('refuses to archive twice', function (): void {
    $course = drafted();
    $course->archive(at('2026-02-01 09:00:00'));

    expect(fn () => $course->archive(at('2026-02-02 09:00:00')))
        ->toThrow(CourseAlreadyArchived::class);
});

it('refuses every change to an archived course', function (string $change): void {
    $course = drafted();
    $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
    $course->archive(at('2026-02-01 09:00:00'));

    $call = match ($change) {
        'add' => fn () => $course->addLesson(uuid(11), 'Second', at('2026-03-01 09:00:00')),
        'rename' => fn () => $course->renameLesson(uuid(10), 'Other', at('2026-03-01 09:00:00')),
        'remove' => fn () => $course->removeLesson(uuid(10)),
        'prerequisite' => fn () => $course->declarePrerequisite(uuid(11), uuid(10)),
        'publish' => fn () => $course->publish(at('2026-03-01 09:00:00')),
        default => throw new LogicException(sprintf('unknown change %s', $change)),
    };

    expect($call)->toThrow(ArchivedCourseCannotBeEdited::class);
})->with(['add', 'rename', 'remove', 'prerequisite', 'publish']);

it('reports every rule violation with its own error code', function (Closure $violation, string $code): void {
    $caught = null;

    try {
        $violation();
    } catch (DomainRuleViolation $thrown) {
        $caught = $thrown;
    }

    expect($caught)->not->toBeNull()
        ->and($caught?->errorCode())->toBe($code);
})->with([
    'invalid_course_code' => [fn () => new CourseCode('!'), 'invalid_course_code'],
    'invalid_course_title' => [fn () => Course::draft(uuid(1), new CourseCode('BLS'), '', at('2026-01-01 09:00:00')), 'invalid_course_title'],
    'course_has_no_lessons' => [fn () => drafted()->publish(at('2026-01-02 09:00:00')), 'course_has_no_lessons'],
    'course_already_published' => [function (): void {
        $course = drafted();
        $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
        $course->publish(at('2026-01-02 09:00:00'));
        $course->publish(at('2026-01-03 09:00:00'));
    }, 'course_already_published'],
    'course_already_archived' => [function (): void {
        $course = drafted();
        $course->archive(at('2026-02-01 09:00:00'));
        $course->archive(at('2026-02-02 09:00:00'));
    }, 'course_already_archived'],
    'archived_course_cannot_be_edited' => [function (): void {
        $course = drafted();
        $course->archive(at('2026-02-01 09:00:00'));
        $course->addLesson(uuid(10), 'First', at('2026-03-01 09:00:00'));
    }, 'archived_course_cannot_be_edited'],
    'published_course_cannot_be_edited' => [function (): void {
        $course = drafted();
        $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
        $course->publish(at('2026-01-02 09:00:00'));
        $course->removeLesson(uuid(10));
    }, 'published_course_cannot_be_edited'],
    'lesson_not_in_course' => [fn () => drafted()->removeLesson(uuid(99)), 'lesson_not_in_course'],
    'invalid_prerequisite' => [function (): void {
        $course = drafted();
        $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
        $course->declarePrerequisite(uuid(10), uuid(10));
    }, 'invalid_prerequisite'],
    'prerequisite_would_break' => [function (): void {
        $course = drafted();
        $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
        $course->addLesson(uuid(11), 'Second', at('2026-01-01 11:00:00'));
        $course->declarePrerequisite(uuid(11), uuid(10));
        $course->removeLesson(uuid(10));
    }, 'prerequisite_would_break'],
    'invalid_curriculum' => [fn () => Curriculum::of([new Lesson(uuid(10), 'First', 2)]), 'invalid_curriculum'],
    'invalid_lesson_title' => [fn () => new Lesson(uuid(10), '', 1), 'invalid_lesson_title'],
    'lesson_already_in_course' => [function (): void {
        $course = drafted();
        $course->addLesson(uuid(10), 'First', at('2026-01-01 10:00:00'));
        $course->addLesson(uuid(10), 'Again', at('2026-01-01 11:00:00'));
    }, 'lesson_already_in_course'],
]);
