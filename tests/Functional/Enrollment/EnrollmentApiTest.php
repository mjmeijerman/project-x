<?php

declare(strict_types=1);

use App\Models\User;
use Credentia\Enrollment\Application\Command\EnrollLearner;
use Credentia\Enrollment\Domain\Event\EnrollmentRequested;
use Credentia\Enrollment\Domain\Event\LearnerEnrolled;
use Credentia\Shared\Application\CommandBus;
use Credentia\Shared\Application\EventDispatcher;
use Illuminate\Support\Facades\DB;
use Tests\Support\RecordingCommandBus;
use Tests\Support\RecordingEventDispatcher;

/*
 * POST /enrollments: the whole chain in one HTTP request.
 *
 * intent event -> listener -> command -> aggregate -> fact event -> outbox, and the
 * response shows the end of it without a single queued step in between.
 */

beforeEach(function (): void {
    emptyEnrollmentSchema();
    emptyCatalogSchema();

    // Enrollment reads the curriculum from its projection, so the course has to be
    // there before a request can enrol anyone in it.
    seedCourseCurriculum(uuid(3), [uuid(10), uuid(11)]);
});

/**
 * @return array<string, mixed>
 */
function enrollmentPayload(): array
{
    return [
        'learner_id' => uuid(2)->toString(),
        'learner_name' => 'Anna de Vries',
        'course_id' => uuid(3)->toString(),
    ];
}

it('refuses an anonymous request', function (): void {
    $this->postJson('/enrollments', enrollmentPayload())->assertStatus(401);

    expect(DB::connection('enrollment')->table('enrollments')->count())->toBe(0);
});

it('refuses a payload without a course', function (): void {
    $payload = enrollmentPayload();
    unset($payload['course_id']);

    $this->actingAs(User::factory()->create())
        ->postJson('/enrollments', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors('course_id');
});

it('refuses an enrollment in a course with no published curriculum', function (): void {
    $payload = enrollmentPayload();
    $payload['course_id'] = uuid(99)->toString();

    $this->actingAs(User::factory()->create())
        ->postJson('/enrollments', $payload)
        ->assertStatus(409)
        ->assertJson(['error' => 'course_not_published']);

    expect(DB::connection('enrollment')->table('enrollments')->count())->toBe(0);
});

it('refuses an enrollment in an archived course', function (): void {
    seedCourseCurriculum(uuid(4), [uuid(10)], [], 'archived');

    $payload = enrollmentPayload();
    $payload['course_id'] = uuid(4)->toString();

    $this->actingAs(User::factory()->create())
        ->postJson('/enrollments', $payload)
        ->assertStatus(409)
        ->assertJson(['error' => 'course_not_published']);
});

it('refuses a payload with an identifier that is not a uuid', function (): void {
    $payload = enrollmentPayload();
    $payload['learner_id'] = 'not-a-uuid';

    $this->actingAs(User::factory()->create())
        ->postJson('/enrollments', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors('learner_id');
});

it('enrols a learner and answers with the end of the chain', function (): void {
    $recorder = new RecordingCommandBus(app(CommandBus::class));
    $this->app->instance(CommandBus::class, $recorder);

    $events = new RecordingEventDispatcher(app(EventDispatcher::class));
    $this->app->instance(EventDispatcher::class, $events);

    $response = $this->actingAs(User::factory()->create())
        ->postJson('/enrollments', enrollmentPayload())
        ->assertStatus(201)
        ->assertJson([
            'learner_id' => uuid(2)->toString(),
            'course_id' => uuid(3)->toString(),
            'status' => 'active',
            'completed_lessons' => [],
            'curriculum' => [uuid(10)->toString(), uuid(11)->toString()],
        ]);

    $enrollmentId = $response->json('id');

    // The chain, in order: one intent event, one command, one fact event.
    expect($events->names())->toBe([EnrollmentRequested::class, LearnerEnrolled::class])
        ->and($recorder->names())->toBe([EnrollLearner::class]);

    // The curriculum came from the projection, not from the request body.
    expect($response->json('curriculum'))->toBe([uuid(10)->toString(), uuid(11)->toString()]);

    // The aggregate is stored and the fact event waits in the outbox for the relay.
    expect(DB::connection('enrollment')->table('enrollments')->where('id', $enrollmentId)->count())->toBe(1)
        ->and(DB::connection('enrollment')->table('outbox_messages')->where('event_name', 'enrollment.learner_enrolled')->count())->toBe(1);
});

it('names the correlation id of the request in the response', function (): void {
    $correlationId = uuid(777)->toString();

    $response = $this->actingAs(User::factory()->create())
        ->postJson('/enrollments', enrollmentPayload(), ['X-Correlation-Id' => $correlationId])
        ->assertStatus(201);

    expect($response->headers->get('X-Correlation-Id'))->toBe($correlationId)
        ->and(DB::connection('enrollment')->table('outbox_messages')->first()?->correlation_id)->toBe($correlationId);
});
