<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\RecordingCommandBus;
use Tests\Support\RecordingEventDispatcher;
use Vakproef\Enrollment\Application\Command\CompleteLesson;
use Vakproef\Enrollment\Domain\Event\EnrollmentCompleted;
use Vakproef\Enrollment\Domain\Event\LessonCompleted;
use Vakproef\Enrollment\Domain\Event\LessonCompletionRequested;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Application\EventDispatcher;

/*
 * POST /enrollments/{id}/lessons/{lesson}: 200 with the new state, 409 when the
 * domain refuses, 404 when the enrollment is unknown, and never a 500.
 */

beforeEach(function (): void {
    emptyEnrollmentSchema();
    emptyCatalogSchema();

    seedCourseCurriculum(uuid(3), [uuid(10)]);
});

function enrolOneLessonCourse(): string
{
    $response = withApiToken(traineeToken())
        ->postJson('/enrollments', [
            'learner_id' => uuid(2)->toString(),
            'learner_name' => 'Anna de Vries',
            'course_id' => uuid(3)->toString(),
        ])
        ->assertStatus(201);

    return (string) $response->json('id');
}

it('refuses an anonymous request', function (): void {
    $enrollmentId = enrolOneLessonCourse();

    // The enrolment above was written with a token, so the request below has to lose more
    // than the header: the guard still has the account that asked last.
    $this->flushHeaders();
    app('auth')->forgetGuards();

    $this->postJson(sprintf('/enrollments/%s/lessons/%s', $enrollmentId, uuid(10)->toString()))
        ->assertStatus(401);
});

it('completes the lesson and answers with a completed enrollment', function (): void {
    $enrollmentId = enrolOneLessonCourse();

    $recorder = new RecordingCommandBus(app(CommandBus::class));
    $this->app->instance(CommandBus::class, $recorder);

    $events = new RecordingEventDispatcher(app(EventDispatcher::class));
    $this->app->instance(EventDispatcher::class, $events);

    withApiToken(traineeToken())
        ->postJson(sprintf('/enrollments/%s/lessons/%s', $enrollmentId, uuid(10)->toString()))
        ->assertStatus(200)
        ->assertJson([
            'id' => $enrollmentId,
            'status' => 'completed',
            'completed_lessons' => [uuid(10)->toString()],
        ]);

    expect($events->names())->toBe([LessonCompletionRequested::class, LessonCompleted::class, EnrollmentCompleted::class])
        ->and($recorder->names())->toBe([CompleteLesson::class]);

    $names = DB::connection('enrollment')->table('outbox_messages')->orderBy('occurred_at')->pluck('event_name')->all();

    expect($names)->toContain('enrollment.lesson_completed')
        ->and($names)->toContain('enrollment.enrollment_completed');
});

it('answers 409 when the lesson is not in the curriculum', function (): void {
    $enrollmentId = enrolOneLessonCourse();

    withApiToken(traineeToken())
        ->postJson(sprintf('/enrollments/%s/lessons/%s', $enrollmentId, uuid(99)->toString()))
        ->assertStatus(409)
        ->assertJson(['error' => 'lesson_not_in_curriculum']);
});

it('answers 409 when the same lesson is completed twice', function (): void {
    seedCourseCurriculum(uuid(3), [uuid(10), uuid(11)]);

    $response = withApiToken(traineeToken())
        ->postJson('/enrollments', [
            'learner_id' => uuid(2)->toString(),
            'learner_name' => 'Anna de Vries',
            'course_id' => uuid(3)->toString(),
        ])
        ->assertStatus(201);

    $url = sprintf('/enrollments/%s/lessons/%s', (string) $response->json('id'), uuid(10)->toString());
    $token = traineeToken();

    withApiToken($token)->postJson($url)->assertStatus(200);

    withApiToken($token)->postJson($url)
        ->assertStatus(409)
        ->assertJson(['error' => 'lesson_already_completed']);
});

it('answers 409 when the prerequisites of the lesson are not met', function (): void {
    // The prerequisite is Catalog's, projected into Enrollment: the request no longer
    // has any say in it.
    seedCourseCurriculum(uuid(4), [uuid(10), uuid(11)], [[
        'lesson_id' => uuid(11)->toString(),
        'required_lesson_ids' => [uuid(10)->toString()],
    ]]);

    $response = withApiToken(traineeToken())
        ->postJson('/enrollments', [
            'learner_id' => uuid(2)->toString(),
            'learner_name' => 'Anna de Vries',
            'course_id' => uuid(4)->toString(),
        ])
        ->assertStatus(201);

    withApiToken(traineeToken())
        ->postJson(sprintf('/enrollments/%s/lessons/%s', (string) $response->json('id'), uuid(11)->toString()))
        ->assertStatus(409)
        ->assertJson(['error' => 'prerequisites_not_met']);
});

it('answers 404 for an enrollment that does not exist', function (): void {
    withApiToken(traineeToken())
        ->postJson(sprintf('/enrollments/%s/lessons/%s', uuid(555)->toString(), uuid(10)->toString()))
        ->assertStatus(404)
        ->assertJson(['error' => 'enrollment_not_found']);
});

it('answers 404 for a lesson id that is not a uuid', function (): void {
    withApiToken(traineeToken())
        ->postJson(sprintf('/enrollments/%s/lessons/%s', uuid(555)->toString(), 'not-a-uuid'))
        ->assertStatus(404);
});

it('answers 409 when the enrollment is cancelled', function (): void {
    $enrollmentId = enrolOneLessonCourse();

    DB::connection('enrollment')->table('enrollments')->where('id', $enrollmentId)->update(['status' => 'cancelled']);

    withApiToken(traineeToken())
        ->postJson(sprintf('/enrollments/%s/lessons/%s', $enrollmentId, uuid(10)->toString()))
        ->assertStatus(409)
        ->assertJson(['error' => 'enrollment_not_active']);
});
