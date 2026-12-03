<?php

declare(strict_types=1);

use Vakproef\Catalog\Domain\Course;
use Vakproef\Catalog\Domain\CourseCode;
use Vakproef\Catalog\Domain\Exception\CourseNotOpenForEnrollment;

/*
 * The predicates the panel asks. Hiding an action is proven here, at the source, and
 * not by a template that happens to agree with the rule of the day.
 */

function predicateCourse(): Course
{
    return Course::draft(uuid(11), new CourseCode('bls-2026'), 'Basic life support', at('2026-01-01 09:00:00'));
}

function publishedCourse(): Course
{
    $course = predicateCourse();
    $course->addLesson(uuid(12), 'Reanimatie', at('2026-01-01 10:00:00'));
    $course->publish(at('2026-01-02 09:00:00'));

    return $course;
}

it('allows editing until the course is archived', function (): void {
    $draft = predicateCourse();
    $published = publishedCourse();
    $archived = predicateCourse();
    $archived->archive(at('2026-01-03 09:00:00'));

    expect($draft->canBeEdited())->toBeTrue()
        ->and($published->canBeEdited())->toBeTrue()
        ->and($archived->canBeEdited())->toBeFalse();
});

it('allows publishing only a course that has something to publish', function (): void {
    $empty = predicateCourse();
    $withLesson = predicateCourse();
    $withLesson->addLesson(uuid(13), 'Reanimatie', at('2026-01-01 10:00:00'));
    $archived = predicateCourse();
    $archived->archive(at('2026-01-03 09:00:00'));

    expect($empty->canBePublished())->toBeFalse()
        ->and($withLesson->canBePublished())->toBeTrue()
        ->and(publishedCourse()->canBePublished())->toBeFalse()
        ->and($archived->canBePublished())->toBeFalse();
});

it('allows removing a lesson only while the course is a draft', function (): void {
    $draft = predicateCourse();
    $draft->addLesson(uuid(14), 'Reanimatie', at('2026-01-01 10:00:00'));
    $archived = predicateCourse();
    $archived->archive(at('2026-01-03 09:00:00'));

    expect($draft->canRemoveLesson())->toBeTrue()
        ->and(publishedCourse()->canRemoveLesson())->toBeFalse()
        ->and($archived->canRemoveLesson())->toBeFalse();
});

it('lets a learner into a course only once it is published', function (): void {
    expect(predicateCourse()->acceptsLearners())->toBeFalse()
        ->and(publishedCourse()->acceptsLearners())->toBeTrue();
});

/*
 * The refusal an invitation to a draft ends in. Enrollment shows the same sentence for the
 * same rule, which is why the code, not the class, is the contract: one product message.
 */
it('refuses a seat in a course nobody can enrol in yet', function (): void {
    $exception = CourseNotOpenForEnrollment::for(uuid(11)->toString());

    expect($exception->errorCode())->toBe('course_not_published')
        ->and($exception->getMessage())->toContain(uuid(11)->toString());
});

it('allows archiving anything that is not archived yet', function (): void {
    $archived = predicateCourse();
    $archived->archive(at('2026-01-03 09:00:00'));

    expect(predicateCourse()->canBeArchived())->toBeTrue()
        ->and(publishedCourse()->canBeArchived())->toBeTrue()
        ->and($archived->canBeArchived())->toBeFalse();
});
