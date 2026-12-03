<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Vakproef\Catalog\Application\Command\AddLesson;
use Vakproef\Catalog\Application\Command\ArchiveCourse;
use Vakproef\Catalog\Application\Command\CreateCourse;
use Vakproef\Catalog\Application\Command\PublishCourse;
use Vakproef\Enrollment\Application\CourseCurriculum;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Event\RehydratedEvent;
use Vakproef\Shared\Domain\Id;

/*
 * The boundary, end to end: Catalog writes facts to its outbox, the relay publishes
 * them, and Enrollment's own table changes - without Enrollment ever reading a
 * Catalog table or calling Catalog code.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptyEnrollmentSchema();
});

/**
 * @param  list<Id>  $lessonIds
 */
function publishCourseInCatalog(Id $courseId, array $lessonIds): void
{
    $commands = app(CommandBus::class);

    $commands->dispatch(new CreateCourse($courseId, 'BLS-2026', 'Basic life support', at('2026-01-01 09:00:00')));

    foreach (array_values($lessonIds) as $index => $lessonId) {
        $commands->dispatch(new AddLesson($courseId, $lessonId, sprintf('Lesson %d', $index + 1)));
    }

    // A course is only publishable once its text is in every locale it ships (the
    // publication rule reads the stored translations, not the form that wrote them).
    seedCourseContent($courseId->toString());

    $commands->dispatch(new PublishCourse($courseId));
}

/**
 * @param  list<Id>  $lessonIds
 * @return array<string, mixed>
 */
function publishedCurriculumPayload(Id $courseId, int $version, string $status, array $lessonIds): array
{
    $lessons = [];
    $position = 1;

    foreach ($lessonIds as $lessonId) {
        $lessons[] = ['lesson_id' => $lessonId->toString(), 'title' => 'Lesson', 'position' => $position];
        $position++;
    }

    return [
        'course_id' => $courseId->toString(),
        'version' => $version,
        'status' => $status,
        'lessons' => $lessons,
        'prerequisites' => [],
        'occurred_at' => at('2026-01-02 09:00:00')->format(DATE_ATOM),
    ];
}

it('projects a published course into the enrollment schema', function (): void {
    $courseId = uuid(1);

    publishCourseInCatalog($courseId, [uuid(10), uuid(11)]);

    expect(DB::connection('enrollment')->table('course_curriculum')->count())->toBe(0)
        ->and(app(CourseCurriculum::class)->publishedCourse($courseId))->toBeNull();

    $exitCode = Artisan::call('catalog:outbox:relay');

    $row = DB::connection('enrollment')->table('course_curriculum')->where('course_id', $courseId->toString())->first();
    $curriculum = app(CourseCurriculum::class)->publishedCourse($courseId);

    expect($exitCode)->toBe(0)
        ->and($row)->not->toBeNull()
        ->and($row?->status)->toBe('published')
        ->and($row?->version)->toBe(4)
        ->and($curriculum)->not->toBeNull()
        ->and($curriculum?->isEmpty())->toBeFalse()
        ->and($curriculum?->lessons)->toHaveCount(2)
        ->and($curriculum?->lessons[0]->equals(uuid(10)))->toBeTrue()
        ->and($curriculum?->prerequisites)->toBe([]);
});

it('projects the prerequisites a curriculum event carries', function (): void {
    $courseId = uuid(1);
    $payload = publishedCurriculumPayload($courseId, 4, 'published', [uuid(10), uuid(11)]);
    $payload['prerequisites'] = [
        ['lesson_id' => uuid(11)->toString(), 'required_lesson_ids' => [uuid(10)->toString()]],
    ];

    app(EventDispatcher::class)->dispatch(new RehydratedEvent(
        uuid(504),
        at('2026-01-02 09:00:00'),
        'catalog.course_published',
        $payload,
    ));

    $curriculum = app(CourseCurriculum::class)->publishedCourse($courseId);

    expect($curriculum?->prerequisites)->toHaveCount(1)
        ->and($curriculum?->prerequisites[0]->lessonId()->equals(uuid(11)))->toBeTrue()
        ->and($curriculum?->prerequisites[0]->requiredLessons()[0]->equals(uuid(10)))->toBeTrue();
});

it('applies a re-delivered event once', function (): void {
    $courseId = uuid(1);
    $event = new RehydratedEvent(
        uuid(500),
        at('2026-01-02 09:00:00'),
        'catalog.course_published',
        publishedCurriculumPayload($courseId, 4, 'published', [uuid(10)]),
    );

    $dispatcher = app(EventDispatcher::class);
    $dispatcher->dispatch($event);

    DB::connection('enrollment')->table('course_curriculum')->where('course_id', $courseId->toString())->update([
        'version' => 99,
    ]);

    $dispatcher->dispatch($event);

    expect(DB::connection('enrollment')->table('course_curriculum')->where('course_id', $courseId->toString())->value('version'))->toBe(99)
        ->and(DB::connection('enrollment')->table('processed_events')->count())->toBe(1);
});

it('ignores an event older than the row it already has', function (): void {
    $courseId = uuid(1);
    $dispatcher = app(EventDispatcher::class);

    $dispatcher->dispatch(new RehydratedEvent(
        uuid(501),
        at('2026-01-03 09:00:00'),
        'catalog.course_published',
        publishedCurriculumPayload($courseId, 5, 'published', [uuid(10), uuid(11)]),
    ));

    $dispatcher->dispatch(new RehydratedEvent(
        uuid(502),
        at('2026-01-02 09:00:00'),
        'catalog.lesson_added',
        publishedCurriculumPayload($courseId, 2, 'draft', [uuid(10)]),
    ));

    $row = DB::connection('enrollment')->table('course_curriculum')->where('course_id', $courseId->toString())->first();

    expect($row?->version)->toBe(5)
        ->and($row?->status)->toBe('published')
        ->and(count((array) json_decode((string) $row?->lessons, true)))->toBe(2)
        ->and(DB::connection('enrollment')->table('processed_events')->count())->toBe(2);
});

it('ignores the payload of another context', function (): void {
    app(EventDispatcher::class)->dispatch(new RehydratedEvent(
        uuid(503),
        at('2026-01-02 09:00:00'),
        'enrollment.learner_enrolled',
        ['enrollment_id' => uuid(1)->toString(), 'lesson_count' => 2],
    ));

    expect(DB::connection('enrollment')->table('course_curriculum')->count())->toBe(0)
        ->and(DB::connection('enrollment')->table('processed_events')->count())->toBe(0);
});

it('refuses to enrol in a draft course', function (): void {
    $courseId = uuid(1);

    app(CommandBus::class)->dispatch(new CreateCourse($courseId, 'BLS-2026', 'Basic life support', at('2026-01-01 09:00:00')));
    app(CommandBus::class)->dispatch(new AddLesson($courseId, uuid(10), 'Hands only'));

    Artisan::call('catalog:outbox:relay');

    // catalog.course_drafted and catalog.lesson_added are projected, but a draft is
    // not a course anyone may enrol in.
    expect(app(CourseCurriculum::class)->publishedCourse($courseId))->toBeNull();
});

it('drops a course out of the projection when it is archived', function (): void {
    $courseId = uuid(1);

    publishCourseInCatalog($courseId, [uuid(10)]);
    Artisan::call('catalog:outbox:relay');

    expect(app(CourseCurriculum::class)->publishedCourse($courseId))->not->toBeNull();

    app(CommandBus::class)->dispatch(new ArchiveCourse($courseId));
    Artisan::call('catalog:outbox:relay');

    $row = DB::connection('enrollment')->table('course_curriculum')->where('course_id', $courseId->toString())->first();

    expect(app(CourseCurriculum::class)->publishedCourse($courseId))->toBeNull()
        ->and($row?->status)->toBe('archived');
});
