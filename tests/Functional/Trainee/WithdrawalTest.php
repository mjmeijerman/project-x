<?php

declare(strict_types=1);

use App\Models\TraineeUser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;

/*
 * Verwijderen: the learner's own way out of a course.
 *
 * The panel has had "revoke" since access was a thing; until now a trainee who wanted
 * to stop had no button at all, and the only way out was asking an admin. This is the
 * same effect through the same write path, said in the learner's words - and the two
 * assertions that matter are that the course is gone from the next request (404, not a
 * greyed-out page) and that a certificate that was already earned survives it.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptyCatalogSchema();
    emptySharedSchema();

    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');

    Mail::fake();
});

/**
 * A trainee with a live enrollment on the seeded course.
 *
 * @return array{learner: TraineeUser, enrollment: Id}
 */
function enrolledForWithdrawal(): array
{
    $trainee = aTrainee();
    $learnerId = Id::fromString((string) $trainee->getKey());

    $enrollment = Enrollment::enroll(
        uuid(3),
        $learnerId,
        learnerName('Anna de Vries'),
        uuid(2),
        [uuid(10), uuid(11)],
        [],
        at('2026-01-01 09:00:00'),
    );

    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();

    return ['learner' => $trainee, 'enrollment' => $enrollment->id()];
}

it('takes the course off the list and answers 404 on the next request', function (): void {
    ['learner' => $learner] = enrolledForWithdrawal();
    $url = '/mijn-cursussen/'.uuid(2)->toString();

    $this->actingAs($learner, 'trainee')->get($url)->assertOk();
    $this->actingAs($learner, 'trainee')->get('/mijn-cursussen')->assertSee('EHBO voor de praktijk');

    $this->actingAs($learner, 'trainee')
        ->post($url.'/verwijderen')
        ->assertRedirect('/mijn-cursussen')
        ->assertSessionHas('status', __('trainee.courses.withdrawn'));

    expect(DB::connection('enrollment')->table('enrollments')->value('status'))->toBe('withdrawn');

    $this->actingAs($learner, 'trainee')->get($url)->assertNotFound();
    $this->actingAs($learner, 'trainee')
        ->get('/mijn-cursussen')
        ->assertOk()
        ->assertDontSee('EHBO voor de praktijk')
        ->assertSee(__('trainee.courses.empty'));
});

it('records the fact through the write path, so the panel can see why the seat went', function (): void {
    ['learner' => $learner, 'enrollment' => $enrollmentId] = enrolledForWithdrawal();

    $this->actingAs($learner, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/verwijderen')
        ->assertRedirect('/mijn-cursussen');

    $record = DB::connection('enrollment')->table('outbox_messages')
        ->where('event_name', 'enrollment.withdrawn')
        ->first();

    expect($record)->not->toBeNull()
        ->and(json_decode((string) $record?->payload, true)['enrollment_id'])->toBe($enrollmentId->toString())
        ->and($record?->status)->toBe('pending');
});

it('leaves an issued certificate alone, because the work was done', function (): void {
    ['learner' => $learner] = enrolledForWithdrawal();

    DB::connection('certification')->table('certificates')->insert([
        'id' => uuid(500)->toString(),
        'number' => 'CERT-2026-000123',
        'learner_id' => (string) $learner->getKey(),
        'learner_name' => 'Anna de Vries',
        'course_id' => uuid(2)->toString(),
        'course_title' => 'EHBO voor de praktijk',
        'issued_at' => '2026-02-01 10:00:00',
        'revoked_at' => null,
        'revoke_reason' => null,
    ]);

    $this->actingAs($learner, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/verwijderen')
        ->assertRedirect('/mijn-cursussen');

    $this->get('/certificates/CERT-2026-000123')
        ->assertOk()
        ->assertSee('CERT-2026-000123')
        ->assertDontSee('Ingetrokken');
});

it('refuses a withdrawal on a course the trainee never had, with the same 404 as everywhere else', function (): void {
    ['learner' => $learner] = enrolledForWithdrawal();

    $this->actingAs($learner, 'trainee')
        ->post('/mijn-cursussen/'.uuid(9)->toString().'/verwijderen')
        ->assertNotFound();
});

it('does not answer a signed-out visitor', function (): void {
    $this->post('/mijn-cursussen/'.uuid(2)->toString().'/verwijderen')->assertRedirect('/login');
});
