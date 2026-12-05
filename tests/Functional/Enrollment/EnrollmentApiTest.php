<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\RecordingCommandBus;
use Tests\Support\RecordingEventDispatcher;
use Vakproef\Enrollment\Application\Command\EnrollLearner;
use Vakproef\Enrollment\Domain\Event\EnrollmentRequested;
use Vakproef\Enrollment\Domain\Event\LearnerEnrolled;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Application\EventDispatcher;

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

    withApiToken(traineeToken())
        ->postJson('/enrollments', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors('course_id');
});

it('answers 404 for a course nobody ever published, and 409 for one that is merely unpublished (PW-09)', function (): void {
    // An identifier Catalog never issued is not a course that is not ready: there is no
    // such course, and 404 is what that means on every other route in this API.
    $unknown = enrollmentPayload();
    $unknown['course_id'] = uuid(99)->toString();

    withApiToken(traineeToken())
        ->postJson('/enrollments', $unknown)
        ->assertStatus(404)
        ->assertJson(['error' => 'course_not_found']);

    // A draft is a course that exists and is not enrollable yet: 409, and the sentence
    // that says so, because the caller can wait instead of fixing their identifier.
    seedCourseCurriculum(uuid(5), [uuid(10)], [], 'draft');

    $draft = enrollmentPayload();
    $draft['course_id'] = uuid(5)->toString();

    withApiToken(traineeToken())
        ->postJson('/enrollments', $draft)
        ->assertStatus(409)
        ->assertJson(['error' => 'course_not_published']);

    expect(DB::connection('enrollment')->table('enrollments')->count())->toBe(0);
});

it('refuses an enrollment in an archived course', function (): void {
    seedCourseCurriculum(uuid(4), [uuid(10)], [], 'archived');

    $payload = enrollmentPayload();
    $payload['course_id'] = uuid(4)->toString();

    withApiToken(traineeToken())
        ->postJson('/enrollments', $payload)
        ->assertStatus(409)
        ->assertJson(['error' => 'course_not_published']);
});

it('refuses the second enrollment of one learner in one course, and names the rule (PW-01)', function (): void {
    withApiToken(traineeToken())
        ->postJson('/enrollments', enrollmentPayload())
        ->assertStatus(201);

    // The same token, the same body, the same course: one learner has one seat, and the
    // answer is the code the invitation path already shows for the same fact.
    withApiToken(traineeToken())
        ->postJson('/enrollments', enrollmentPayload())
        ->assertStatus(409)
        ->assertJson(['error' => 'trainee_already_in_course']);

    expect(DB::connection('enrollment')->table('enrollments')->count())->toBe(1)
        ->and(DB::connection('enrollment')->table('outbox_messages')->where('event_name', 'enrollment.learner_enrolled')->count())->toBe(1);
});

it('shows the course once in the learner\'s own list (PW-01)', function (): void {
    emptyTraineeSchema();
    seedCourseCurriculum(uuid(3), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');

    $learner = aLearnerAccount(uuid(2));

    withApiToken(traineeToken())
        ->postJson('/enrollments', enrollmentPayload())
        ->assertStatus(201);

    withApiToken(traineeToken())
        ->postJson('/enrollments', enrollmentPayload())
        ->assertStatus(409);

    // The finding's visible half: the list is a list, and one seat is one card. A card
    // prints the course title once, so a title printed twice is the course listed twice.
    $list = (string) $this->actingAs($learner, 'trainee')->get('/mijn-cursussen')->assertOk()->getContent();

    expect(substr_count($list, 'EHBO voor de praktijk'))->toBe(1);
});

it('refuses a payload with an identifier that is not a uuid', function (): void {
    $payload = enrollmentPayload();
    $payload['learner_id'] = 'not-a-uuid';

    withApiToken(traineeToken())
        ->postJson('/enrollments', $payload)
        ->assertStatus(422)
        ->assertJsonValidationErrors('learner_id');
});

it('enrols a learner and answers with the end of the chain', function (): void {
    $recorder = new RecordingCommandBus(app(CommandBus::class));
    $this->app->instance(CommandBus::class, $recorder);

    $events = new RecordingEventDispatcher(app(EventDispatcher::class));
    $this->app->instance(EventDispatcher::class, $events);

    $response = withApiToken(traineeToken())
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

    $response = withApiToken(traineeToken())
        ->postJson('/enrollments', enrollmentPayload(), ['X-Correlation-Id' => $correlationId])
        ->assertStatus(201);

    expect($response->headers->get('X-Correlation-Id'))->toBe($correlationId)
        ->and(DB::connection('enrollment')->table('outbox_messages')->first()?->correlation_id)->toBe($correlationId);
});
