<?php

declare(strict_types=1);

use App\Http\Support\ApiAbilities;
use Illuminate\Support\Facades\DB;
use Vakproef\Shared\Domain\Account\Audience;

/*
 * Who the JSON API thinks is calling.
 *
 * Three answers, in the order they are decided: a token that is not live is a 401 and
 * nothing else is looked at; a live token without the scope for this route is a 403
 * before a controller runs; a live token with the scope is still only one account, and
 * what that account may do - and whose enrollment this is - is the policy's answer, 403
 * or 404. A 500 anywhere here means the API told a caller something about itself.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptyEnrollmentSchema();
    // The learner row is state this file changes: one of the tests revokes it, and a
    // revoked row that outlives its test would answer 401 to everything after it.
    emptyTraineeSchema();

    seedCourseCurriculum(uuid(3), [uuid(10)]);
});

/**
 * @return array<string, string>
 */
function apiEnrollmentPayload(): array
{
    return [
        'learner_id' => uuid(2)->toString(),
        'learner_name' => 'Anna de Vries',
        'course_id' => uuid(3)->toString(),
    ];
}

it('refuses a token that was never issued', function (): void {
    withApiToken('1|'.str_repeat('a', 40))
        ->postJson('/enrollments', apiEnrollmentPayload())
        ->assertStatus(401);

    expect(DB::connection('enrollment')->table('enrollments')->count())->toBe(0);
});

it('answers 401 to an anonymous caller, whether or not it asked for json (PW-05)', function (): void {
    // A script that forgot the Accept header is who this finding is about: the answer used
    // to be 302 to /login, which a machine follows into an HTML form and reads as "the
    // endpoint moved". The API has no login page, so it says who it is talking to: nobody.
    $this->post('/enrollments', apiEnrollmentPayload())
        ->assertStatus(401)
        ->assertJsonStructure(['message']);

    $this->postJson('/enrollments', apiEnrollmentPayload())
        ->assertStatus(401)
        ->assertJsonStructure(['message']);

    expect(DB::connection('enrollment')->table('enrollments')->count())->toBe(0);

    // The web is untouched: a guest on a page still goes to the login form, because that
    // is a person and a redirect is what a person can act on.
    $this->get('/mijn-cursussen')->assertStatus(302)->assertRedirect('/login');
});

it('refuses a token that has expired', function (): void {
    $expired = anAdmin()->createToken('test', ApiAbilities::defaultsFor(Audience::Admin), at('-1 minute'))->plainTextToken;

    withApiToken($expired)
        ->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(401);

    expect(DB::connection('catalog')->table('courses')->count())->toBe(0);
});

it('refuses the token of an account that was revoked', function (string $column): void {
    $admin = anAdmin();
    $token = apiToken($admin, ApiAbilities::defaultsFor(Audience::Admin));

    DB::connection('shared')->table('admin_users')->where('id', $admin->getKey())->update([$column => '2026-01-02 09:00:00']);

    withApiToken($token)
        ->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(401);

    expect(DB::connection('catalog')->table('courses')->count())->toBe(0);
})->with(['revoked_at', 'deleted_at']);

it('refuses a learner token whose account was revoked', function (): void {
    $token = traineeToken();

    DB::connection('trainee')->table('trainees')
        ->where('id', uuid(2)->toString())
        ->update(['revoked_at' => '2026-01-02 09:00:00']);

    withApiToken($token)
        ->postJson('/enrollments', apiEnrollmentPayload())
        ->assertStatus(401);
});

it('keeps a learner token out of a course write', function (): void {
    withApiToken(traineeToken())
        ->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(403)
        ->assertJson(['message' => 'Invalid ability provided.']);

    expect(DB::connection('catalog')->table('courses')->count())->toBe(0);
});

it('keeps an admin token out of an enrollment write', function (): void {
    withApiToken(adminToken())
        ->postJson('/enrollments', apiEnrollmentPayload())
        ->assertStatus(403)
        ->assertJson(['message' => 'Invalid ability provided.']);

    expect(DB::connection('enrollment')->table('enrollments')->count())->toBe(0);
});

it('keeps a learner token out of a revocation', function (): void {
    withApiToken(traineeToken())
        ->postJson(sprintf('/certificates/%s/revoke', uuid(7)->toString()), ['reason' => 'Fraud'])
        ->assertStatus(403);
});

it('keeps a token out of the route its abilities do not cover', function (): void {
    // An admin token narrowed to course writes: the same account, a smaller scope, and a
    // revocation it may not perform.
    $token = apiToken(anAdmin(), [ApiAbilities::COURSES_WRITE]);

    withApiToken($token)
        ->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(201);

    withApiToken($token)
        ->postJson(sprintf('/certificates/%s/revoke', uuid(7)->toString()), ['reason' => 'Fraud'])
        ->assertStatus(403);
});

it('lets either account kind read a course', function (): void {
    $courseId = (string) withApiToken(adminToken())
        ->postJson('/courses', ['code' => 'BLS-2026', 'title' => 'Basic life support'])
        ->assertStatus(201)
        ->json('id');

    // Reading is the one route with no ability: a learner looks at what they may enrol in,
    // and an admin looks at what they maintain.
    withApiToken(traineeToken())
        ->getJson(sprintf('/courses/%s', $courseId))
        ->assertStatus(200);

    withApiToken(adminToken())
        ->getJson(sprintf('/courses/%s', $courseId))
        ->assertStatus(200);
});

it('answers 404, not 403, for an enrollment that belongs to another learner', function (): void {
    $enrollmentId = (string) withApiToken(traineeToken())
        ->postJson('/enrollments', apiEnrollmentPayload())
        ->assertStatus(201)
        ->json('id');

    // A learner the enrollment is not theirs: the instance does not confirm that somebody
    // else's enrollment exists, so this answers exactly like an id nobody ever had.
    withApiToken(traineeToken(uuid(5)))
        ->postJson(sprintf('/enrollments/%s/lessons/%s', $enrollmentId, uuid(10)->toString()))
        ->assertStatus(404)
        ->assertJson(['error' => 'enrollment_not_found']);

    // And nothing happened to it: the refusal is not a silent completion.
    expect(DB::connection('enrollment')->table('enrollment_progress')->where('enrollment_id', $enrollmentId)->count())->toBe(0);
});

it('refuses an enrollment for a learner the token does not name', function (): void {
    $payload = apiEnrollmentPayload();
    $payload['learner_id'] = uuid(5)->toString();

    // The scope is right and the route is right; the account is simply not that learner.
    withApiToken(traineeToken())
        ->postJson('/enrollments', $payload)
        ->assertStatus(403);

    expect(DB::connection('enrollment')->table('enrollments')->count())->toBe(0);
});
