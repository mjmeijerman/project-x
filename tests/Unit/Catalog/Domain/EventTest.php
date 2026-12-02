<?php

declare(strict_types=1);

use Credentia\Catalog\Domain\Curriculum;
use Credentia\Catalog\Domain\Event\CourseArchivalRequested;
use Credentia\Catalog\Domain\Event\CourseArchived;
use Credentia\Catalog\Domain\Event\CourseCreationRequested;
use Credentia\Catalog\Domain\Event\CourseDrafted;
use Credentia\Catalog\Domain\Event\CoursePublicationRequested;
use Credentia\Catalog\Domain\Event\CoursePublished;
use Credentia\Catalog\Domain\Event\CurriculumPayload;
use Credentia\Catalog\Domain\Event\LessonAdded;
use Credentia\Catalog\Domain\Event\LessonAdditionRequested;

/*
 * These events are the API of the context: a renamed key breaks Enrollment's
 * projection, so every payload is pinned here rather than assumed.
 */

function curriculumWithPrerequisite(): Curriculum
{
    return Curriculum::none()
        ->withLesson(uuid(10), 'Hands only')
        ->withLesson(uuid(11), 'Two rescuers')
        ->withPrerequisite(uuid(11), uuid(10));
}

it('writes the curriculum as primitives', function (): void {
    $curriculum = curriculumWithPrerequisite();

    expect(CurriculumPayload::lessons($curriculum))->toBe([
        ['lesson_id' => uuid(10)->toString(), 'title' => 'Hands only', 'position' => 1],
        ['lesson_id' => uuid(11)->toString(), 'title' => 'Two rescuers', 'position' => 2],
    ])->and(CurriculumPayload::prerequisites($curriculum))->toBe([
        ['lesson_id' => uuid(11)->toString(), 'required_lesson_ids' => [uuid(10)->toString()]],
    ]);
});

it('describes a drafted course', function (): void {
    $event = new CourseDrafted(uuid(90), at('2026-01-01 09:00:00'), uuid(1), 'BLS-2026', 'Basic life support', 1);

    expect($event->eventName())->toBe('catalog.course_drafted')
        ->and($event->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($event->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($event->courseId()->equals(uuid(1)))->toBeTrue()
        ->and($event->version())->toBe(1)
        ->and($event->payload())->toBe([
            'course_id' => uuid(1)->toString(),
            'code' => 'BLS-2026',
            'title' => 'Basic life support',
            'version' => 1,
            'status' => 'draft',
            'occurred_at' => at('2026-01-01 09:00:00')->format(DATE_ATOM),
        ]);
});

it('describes an added lesson with the whole curriculum', function (): void {
    $event = new LessonAdded(uuid(90), at('2026-01-02 09:00:00'), uuid(1), uuid(11), curriculumWithPrerequisite(), 2, 'draft');

    expect($event->eventName())->toBe('catalog.lesson_added')
        ->and($event->lessonId()->equals(uuid(11)))->toBeTrue()
        ->and($event->courseId()->equals(uuid(1)))->toBeTrue()
        ->and($event->version())->toBe(2)
        ->and($event->payload())->toMatchArray([
            'course_id' => uuid(1)->toString(),
            'lesson_id' => uuid(11)->toString(),
            'version' => 2,
            'status' => 'draft',
            'occurred_at' => at('2026-01-02 09:00:00')->format(DATE_ATOM),
        ])
        ->and($event->payload()['lessons'])->toHaveCount(2)
        ->and($event->payload()['prerequisites'])->toHaveCount(1);
});

it('describes a published course with the whole curriculum', function (): void {
    $event = new CoursePublished(uuid(90), at('2026-01-03 09:00:00'), uuid(1), curriculumWithPrerequisite(), 3);

    expect($event->eventName())->toBe('catalog.course_published')
        ->and($event->courseId()->equals(uuid(1)))->toBeTrue()
        ->and($event->version())->toBe(3)
        ->and($event->payload())->toMatchArray([
            'course_id' => uuid(1)->toString(),
            'version' => 3,
            'status' => 'published',
            'occurred_at' => at('2026-01-03 09:00:00')->format(DATE_ATOM),
        ])
        ->and($event->payload()['lessons'])->toHaveCount(2);
});

it('describes an archived course with the curriculum it ended with', function (): void {
    $event = new CourseArchived(uuid(90), at('2026-02-01 09:00:00'), uuid(1), curriculumWithPrerequisite(), 4);

    expect($event->eventName())->toBe('catalog.course_archived')
        ->and($event->courseId()->equals(uuid(1)))->toBeTrue()
        ->and($event->version())->toBe(4)
        ->and($event->payload())->toMatchArray([
            'course_id' => uuid(1)->toString(),
            'version' => 4,
            'status' => 'archived',
            'occurred_at' => at('2026-02-01 09:00:00')->format(DATE_ATOM),
        ])
        ->and($event->payload()['prerequisites'])->toHaveCount(1);
});

it('describes the four intents a controller may dispatch', function (): void {
    $creation = new CourseCreationRequested(uuid(90), at('2026-01-01 09:00:00'), uuid(1), 'BLS-2026', 'Basic life support');
    $addition = new LessonAdditionRequested(uuid(90), at('2026-01-01 09:00:00'), uuid(1), uuid(10), 'Hands only');
    $publication = new CoursePublicationRequested(uuid(90), at('2026-01-01 09:00:00'), uuid(1));
    $archival = new CourseArchivalRequested(uuid(90), at('2026-01-01 09:00:00'), uuid(1));

    expect($creation->eventName())->toBe('catalog.course_creation_requested')
        ->and($creation->code())->toBe('BLS-2026')
        ->and($creation->title())->toBe('Basic life support')
        ->and($creation->payload())->toBe([
            'course_id' => uuid(1)->toString(),
            'code' => 'BLS-2026',
            'title' => 'Basic life support',
            'occurred_at' => at('2026-01-01 09:00:00')->format(DATE_ATOM),
        ])
        ->and($addition->eventName())->toBe('catalog.lesson_addition_requested')
        ->and($addition->lessonId()->equals(uuid(10)))->toBeTrue()
        ->and($addition->title())->toBe('Hands only')
        ->and($addition->payload())->toBe([
            'course_id' => uuid(1)->toString(),
            'lesson_id' => uuid(10)->toString(),
            'title' => 'Hands only',
            'occurred_at' => at('2026-01-01 09:00:00')->format(DATE_ATOM),
        ])
        ->and($publication->eventName())->toBe('catalog.course_publication_requested')
        ->and($publication->payload())->toBe([
            'course_id' => uuid(1)->toString(),
            'occurred_at' => at('2026-01-01 09:00:00')->format(DATE_ATOM),
        ])
        ->and($archival->eventName())->toBe('catalog.course_archival_requested')
        ->and($archival->courseId()->equals(uuid(1)))->toBeTrue()
        ->and($archival->payload())->toBe([
            'course_id' => uuid(1)->toString(),
            'occurred_at' => at('2026-01-01 09:00:00')->format(DATE_ATOM),
        ]);
});

it('gives every intent the same event id it was handed', function (): void {
    $events = [
        new CourseCreationRequested(uuid(90), at('2026-01-01 09:00:00'), uuid(1), 'BLS', 'T'),
        new LessonAdditionRequested(uuid(90), at('2026-01-01 09:00:00'), uuid(1), uuid(10), 'L'),
        new CoursePublicationRequested(uuid(90), at('2026-01-01 09:00:00'), uuid(1)),
        new CourseArchivalRequested(uuid(90), at('2026-01-01 09:00:00'), uuid(1)),
    ];

    foreach ($events as $event) {
        expect($event->eventId()->equals(uuid(90)))->toBeTrue()
            ->and($event->occurredAt())->toEqual(at('2026-01-01 09:00:00'));
    }
});
