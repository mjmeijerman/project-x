<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\RecordingCommandBus;
use Tests\Support\RecordingEventDispatcher;
use Vakproef\Catalog\Application\Command\AddLesson;
use Vakproef\Catalog\Application\Command\ArchiveCourse;
use Vakproef\Catalog\Application\Command\CreateCourse;
use Vakproef\Catalog\Application\Command\PublishCourse;
use Vakproef\Catalog\Domain\Event\CourseArchivalRequested;
use Vakproef\Catalog\Domain\Event\CourseCreationRequested;
use Vakproef\Catalog\Domain\Event\CourseDrafted;
use Vakproef\Catalog\Domain\Event\CoursePublicationRequested;
use Vakproef\Catalog\Domain\Event\LessonAdditionRequested;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Application\EventDispatcher;

/*
 * /courses: the same write path as the rest of the application, one intent event in,
 * the end of the chain in the response, and a 4xx that names the reason.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
});

/**
 * Creates a draft course through the HTTP endpoint and returns its id.
 */
function createCourse(string $code = 'BLS-2026', string $title = 'Basic life support'): string
{
    $response = test()->actingAs(User::factory()->create())
        ->postJson('/courses', ['code' => $code, 'title' => $title])
        ->assertStatus(201);

    return (string) $response->json('id');
}

/**
 * Adds one lesson through the HTTP endpoint and returns its id from the response.
 */
function addLessonTo(string $courseId, string $title = 'Hands only'): void
{
    test()->actingAs(User::factory()->create())
        ->postJson(sprintf('/courses/%s/lessons', $courseId), ['title' => $title])
        ->assertStatus(201);
}

it('refuses an anonymous request', function (): void {
    $this->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(401);

    expect(DB::connection('catalog')->table('courses')->count())->toBe(0);
});

it('refuses a payload without a code', function (): void {
    $this->actingAs(User::factory()->create())
        ->postJson('/courses', ['title' => 'Basic life support'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('code');
});

it('refuses a code that is not a code', function (string $code): void {
    $this->actingAs(User::factory()->create())
        ->postJson('/courses', ['code' => $code, 'title' => 'Basic life support'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('code');
})->with(['!!!', 'a', 'with space', 'BLS_2026', str_repeat('A', 33)]);

it('creates a draft course and answers with it', function (): void {
    $recorder = new RecordingCommandBus(app(CommandBus::class));
    $this->app->instance(CommandBus::class, $recorder);

    $events = new RecordingEventDispatcher(app(EventDispatcher::class));
    $this->app->instance(EventDispatcher::class, $events);

    $response = $this->actingAs(User::factory()->create())
        ->postJson('/courses', ['code' => 'bls-2026', 'title' => 'Basic life support'])
        ->assertStatus(201)
        ->assertJson([
            'code' => 'BLS-2026',
            'title' => 'Basic life support',
            'status' => 'draft',
            'lessons' => [],
            'prerequisites' => [],
        ]);

    // One intent event, one command, one fact event - the chain, in order.
    expect($events->names())->toBe([CourseCreationRequested::class, CourseDrafted::class])
        ->and($recorder->names())->toBe([CreateCourse::class])
        ->and(DB::connection('catalog')->table('courses')->where('id', (string) $response->json('id'))->count())->toBe(1)
        ->and(DB::connection('catalog')->table('catalog_outbox_messages')->where('event_name', 'catalog.course_drafted')->count())->toBe(1);
});

it('adds a lesson and answers with the numbered curriculum', function (): void {
    $courseId = createCourse();

    $this->actingAs(User::factory()->create())
        ->postJson(sprintf('/courses/%s/lessons', $courseId), ['title' => 'Hands only'])
        ->assertStatus(201)
        ->assertJson([
            'lessons' => [['title' => 'Hands only', 'position' => 1]],
        ]);
});

it('refuses a lesson without a title', function (): void {
    $courseId = createCourse();

    $this->actingAs(User::factory()->create())
        ->postJson(sprintf('/courses/%s/lessons', $courseId), ['title' => ''])
        ->assertStatus(422)
        ->assertJsonValidationErrors('title');
});

it('publishes a course and answers with the new status', function (): void {
    $courseId = createCourse();
    addLessonTo($courseId);
    seedCourseContent($courseId);

    $this->actingAs(User::factory()->create())
        ->postJson(sprintf('/courses/%s/publish', $courseId))
        ->assertStatus(200)
        ->assertJson(['status' => 'published']);
});

it('refuses to publish a course without a lesson', function (): void {
    $courseId = createCourse();

    $this->actingAs(User::factory()->create())
        ->postJson(sprintf('/courses/%s/publish', $courseId))
        ->assertStatus(409)
        ->assertJson(['error' => 'course_has_no_lessons']);
});

it('refuses to publish twice', function (): void {
    $courseId = createCourse();
    addLessonTo($courseId);
    seedCourseContent($courseId);

    $user = User::factory()->create();
    $this->actingAs($user)->postJson(sprintf('/courses/%s/publish', $courseId))->assertStatus(200);

    $this->actingAs($user)
        ->postJson(sprintf('/courses/%s/publish', $courseId))
        ->assertStatus(409)
        ->assertJson(['error' => 'course_already_published']);
});

it('archives a course and freezes it', function (): void {
    $courseId = createCourse();
    addLessonTo($courseId);

    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(sprintf('/courses/%s/archive', $courseId))
        ->assertStatus(200)
        ->assertJson(['status' => 'archived']);

    $this->actingAs($user)
        ->postJson(sprintf('/courses/%s/lessons', $courseId), ['title' => 'Too late'])
        ->assertStatus(409)
        ->assertJson(['error' => 'archived_course_cannot_be_edited']);

    $this->actingAs($user)
        ->postJson(sprintf('/courses/%s/archive', $courseId))
        ->assertStatus(409)
        ->assertJson(['error' => 'course_already_archived']);
});

it('shows a course without dispatching anything', function (): void {
    $courseId = createCourse();
    addLessonTo($courseId, 'Hands only');

    $events = new RecordingEventDispatcher(app(EventDispatcher::class));
    $this->app->instance(EventDispatcher::class, $events);

    $this->actingAs(User::factory()->create())
        ->getJson(sprintf('/courses/%s', $courseId))
        ->assertStatus(200)
        ->assertJson([
            'id' => $courseId,
            'code' => 'BLS-2026',
            'status' => 'draft',
        ])
        ->assertJsonPath('lessons.0.position', 1);

    expect($events->names())->toBe([]);
});

it('answers 404 for a course that does not exist', function (): void {
    $user = User::factory()->create();
    $unknown = uuid(999)->toString();

    $this->actingAs($user)->getJson(sprintf('/courses/%s', $unknown))
        ->assertStatus(404)
        ->assertJson(['error' => 'course_not_found']);

    $this->actingAs($user)->postJson(sprintf('/courses/%s/lessons', $unknown), ['title' => 'Nope'])
        ->assertStatus(404)
        ->assertJson(['error' => 'course_not_found']);

    $this->actingAs($user)->postJson(sprintf('/courses/%s/publish', $unknown))
        ->assertStatus(404);

    $this->actingAs($user)->postJson(sprintf('/courses/%s/archive', $unknown))
        ->assertStatus(404);
});

it('dispatches one intent event per write action', function (): void {
    $events = new RecordingEventDispatcher(app(EventDispatcher::class));
    $this->app->instance(EventDispatcher::class, $events);

    $commands = new RecordingCommandBus(app(CommandBus::class));
    $this->app->instance(CommandBus::class, $commands);

    $courseId = createCourse();
    addLessonTo($courseId);
    seedCourseContent($courseId);

    $user = User::factory()->create();
    $this->actingAs($user)->postJson(sprintf('/courses/%s/publish', $courseId))->assertStatus(200);
    $this->actingAs($user)->postJson(sprintf('/courses/%s/archive', $courseId))->assertStatus(200);

    $intents = array_values(array_filter(
        $events->names(),
        static fn (string $name): bool => str_ends_with($name, 'Requested'),
    ));

    expect($intents)->toBe([
        CourseCreationRequested::class,
        LessonAdditionRequested::class,
        CoursePublicationRequested::class,
        CourseArchivalRequested::class,
    ])->and($commands->names())->toBe([
        CreateCourse::class,
        AddLesson::class,
        PublishCourse::class,
        ArchiveCourse::class,
    ]);
});
