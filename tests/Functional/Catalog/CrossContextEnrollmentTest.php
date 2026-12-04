<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/*
 * The acceptance test of this PR: a course is published in Catalog over HTTP, the
 * relay carries the fact across the boundary, and Enrollment enrols a learner in it
 * without the request body saying a word about the curriculum.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptyEnrollmentSchema();
});

it('enrols a learner in the curriculum Catalog published', function (): void {
    $admin = adminToken();

    $courseId = (string) withApiToken($admin)
        ->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(201)
        ->json('id');

    withApiToken($admin)
        ->postJson(sprintf('/courses/%s/lessons', $courseId), ['title' => 'Hands only'])
        ->assertStatus(201);

    withApiToken($admin)
        ->postJson(sprintf('/courses/%s/lessons', $courseId), ['title' => 'Two rescuers'])
        ->assertStatus(201);

    seedCourseContent($courseId);

    withApiToken($admin)
        ->postJson(sprintf('/courses/%s/publish', $courseId))
        ->assertStatus(200);

    // The hop out of Catalog: the projection is fed by the relay, not by the request.
    expect(Artisan::call('catalog:outbox:relay'))->toBe(0)
        ->and(DB::connection('enrollment')->table('course_curriculum')->count())->toBe(1);

    $lessons = DB::connection('enrollment')->table('course_curriculum')
        ->where('course_id', $courseId)
        ->value('lessons');

    $lessonIds = array_map(
        static fn (array $lesson): string => (string) $lesson['lesson_id'],
        (array) json_decode((string) $lessons, true),
    );

    $response = withApiToken(traineeToken())
        ->postJson('/enrollments', [
            'learner_id' => uuid(2)->toString(),
            'learner_name' => 'Anna de Vries',
            'course_id' => $courseId,
        ])
        ->assertStatus(201)
        ->assertJson([
            'learner_id' => uuid(2)->toString(),
            'learner_name' => 'Anna de Vries',
            'course_id' => $courseId,
            'status' => 'active',
            'curriculum' => $lessonIds,
        ]);

    expect($response->json('curriculum'))->toHaveCount(2)
        ->and($response->json('curriculum'))->not->toBe([]);
});

it('refuses an enrollment in a course that is only a draft', function (): void {
    $admin = adminToken();

    $courseId = (string) withApiToken($admin)
        ->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(201)
        ->json('id');

    withApiToken($admin)
        ->postJson(sprintf('/courses/%s/lessons', $courseId), ['title' => 'Hands only'])
        ->assertStatus(201);

    Artisan::call('catalog:outbox:relay');

    withApiToken(traineeToken())
        ->postJson('/enrollments', [
            'learner_id' => uuid(2)->toString(),
            'learner_name' => 'Anna de Vries',
            'course_id' => $courseId,
        ])
        ->assertStatus(409)
        ->assertJson(['error' => 'course_not_published']);

    expect(DB::connection('enrollment')->table('enrollments')->count())->toBe(0);
});

it('refuses an enrollment in a course Catalog archived', function (): void {
    $admin = adminToken();

    $courseId = (string) withApiToken($admin)
        ->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(201)
        ->json('id');

    withApiToken($admin)
        ->postJson(sprintf('/courses/%s/lessons', $courseId), ['title' => 'Hands only'])
        ->assertStatus(201);

    seedCourseContent($courseId);
    withApiToken($admin)->postJson(sprintf('/courses/%s/publish', $courseId))->assertStatus(200);
    Artisan::call('catalog:outbox:relay');

    withApiToken($admin)->postJson(sprintf('/courses/%s/archive', $courseId))->assertStatus(200);
    Artisan::call('catalog:outbox:relay');

    withApiToken(traineeToken())
        ->postJson('/enrollments', [
            'learner_id' => uuid(2)->toString(),
            'learner_name' => 'Anna de Vries',
            'course_id' => $courseId,
        ])
        ->assertStatus(409)
        ->assertJson(['error' => 'course_not_published']);
});

it('enrols in a lesson added after publication', function (): void {
    $admin = adminToken();

    $courseId = (string) withApiToken($admin)
        ->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(201)
        ->json('id');

    withApiToken($admin)
        ->postJson(sprintf('/courses/%s/lessons', $courseId), ['title' => 'Hands only'])
        ->assertStatus(201);

    seedCourseContent($courseId);
    withApiToken($admin)->postJson(sprintf('/courses/%s/publish', $courseId))->assertStatus(200);
    Artisan::call('catalog:outbox:relay');

    withApiToken($admin)
        ->postJson(sprintf('/courses/%s/lessons', $courseId), ['title' => 'Two rescuers'])
        ->assertStatus(201);
    Artisan::call('catalog:outbox:relay');

    withApiToken(traineeToken())
        ->postJson('/enrollments', [
            'learner_id' => uuid(2)->toString(),
            'learner_name' => 'Anna de Vries',
            'course_id' => $courseId,
        ])
        ->assertStatus(201)
        ->assertJsonPath('curriculum', fn (array $curriculum): bool => count($curriculum) === 2);
});
