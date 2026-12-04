<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Infrastructure\Http\VisitorPreferences;

/*
 * The learner shell: the courses this trainee holds, the lessons on one of them, and
 * the certificates that came out of finishing it.
 *
 * Every test here is also an authorisation test. The pages name a course and never an
 * enrollment, the learner id comes from the session, and a course this person is not
 * enrolled in is not "forbidden" - it does not exist for them.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');
});

/**
 * Puts a trainee in a published course, the way the invitation chain does: an
 * enrollment in Enrollment's schema for the id the trainee guard will prove.
 */
function enrolTrainee(Id $learnerId, ?Id $courseId = null, string $name = 'Anna de Vries'): Enrollment
{
    $enrollment = Enrollment::enroll(
        uuid(3),
        $learnerId,
        learnerName($name),
        $courseId ?? uuid(2),
        [uuid(10), uuid(11)],
        [],
        at('2026-01-01 09:00:00'),
    );

    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();

    return $enrollment;
}

it('lists the courses the trainee is enrolled in, with progress', function (): void {
    $trainee = aTrainee();
    enrolTrainee(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen')
        ->assertOk()
        ->assertSee('Mijn cursussen')
        ->assertSee('EHBO voor de praktijk')
        ->assertSee('0 van 2 lessen')
        ->assertSee('/mijn-cursussen/'.uuid(2)->toString(), false);
});

it('says so when there is nothing to show yet', function (): void {
    $trainee = aTrainee();

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen')
        ->assertOk()
        ->assertSee(__('trainee.courses.empty'));

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-certificaten')
        ->assertOk()
        ->assertSee(__('trainee.certificates.empty'));
});

it('shows the course as a list of lessons, in order, with only the open one pressable', function (): void {
    $trainee = aTrainee();
    enrolTrainee(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString())
        ->assertOk()
        ->assertSee('EHBO voor de praktijk')
        ->assertSeeInOrder(['Lesson 1', 'Lesson 2'])
        // The lesson somebody is on is a link to its own page; the one after it is text
        // with the sentence naming what it waits for, not a link that would answer 403.
        ->assertSee('/mijn-cursussen/'.uuid(2)->toString().'/les/1', false)
        ->assertDontSee('/mijn-cursussen/'.uuid(2)->toString().'/les/2', false)
        ->assertSee(__('trainee.quiz.locked_lesson', ['lesson' => '1. Lesson 1']));
});

it('marks a lesson done and shows the result in the same answer', function (): void {
    $trainee = aTrainee();
    enrolTrainee(Id::fromString((string) $trainee->getKey()));

    // The answer to the tick is the lesson's own page, and it already says the lesson is
    // done and points at the next one: no reload needed to see the way on.
    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(10)->toString())
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString().'/les/1');

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString().'/les/1')
        ->assertOk()
        ->assertSee(__('trainee.courses.lesson_completed'))
        ->assertSee(__('trainee.courses.next_lesson'));

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString())
        ->assertOk()
        ->assertSee('1 van 2 lessen')
        ->assertSee(__('trainee.courses.done'));

    expect(DB::connection('enrollment')->table('enrollment_progress')->count())->toBe(1);
});

it('completes the course when the last lesson is done, and says so', function (): void {
    $trainee = aTrainee();
    enrolTrainee(Id::fromString((string) $trainee->getKey()));

    foreach ([uuid(10), uuid(11)] as $lesson) {
        $this->actingAs($trainee, 'trainee')
            ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.$lesson->toString());
    }

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString())
        ->assertOk()
        ->assertSee('2 van 2 lessen')
        ->assertSee(__('trainee.courses.completed'));

    expect(DB::connection('enrollment')->table('enrollments')->firstOrFail()->status)->toBe('completed');
});

it('turns a second click into a sentence instead of an error page', function (): void {
    $trainee = aTrainee();
    enrolTrainee(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(10)->toString());

    $this->actingAs($trainee, 'trainee')
        ->from('/mijn-cursussen/'.uuid(2)->toString())
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(10)->toString())
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString())
        ->assertSessionHasErrors('lesson');

    expect(DB::connection('enrollment')->table('enrollment_progress')->count())->toBe(1);
});

it('answers 404 for a course somebody else is enrolled in', function (): void {
    $anna = aTrainee('anna@example.com');
    $bob = aTrainee('bob@example.com');

    enrolTrainee(Id::fromString((string) $anna->getKey()));

    $this->actingAs($bob, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString())
        ->assertNotFound();

    $this->actingAs($bob, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(10)->toString())
        ->assertNotFound();

    expect(DB::connection('enrollment')->table('enrollment_progress')->count())->toBe(0);
});

it('answers 404 for a course nobody is enrolled in', function (): void {
    $trainee = aTrainee();

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(9)->toString())
        ->assertNotFound();
});

it('takes the course away the moment access is revoked', function (): void {
    $trainee = aTrainee();
    $enrollment = enrolTrainee(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString())
        ->assertOk();

    $enrollment->cancel();
    app(EnrollmentRepository::class)->save($enrollment);

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString())
        ->assertNotFound();

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen')
        ->assertSee(__('trainee.courses.empty'));
});

it('lists the certificates of the trainee, with a link to the public check', function (): void {
    $trainee = aTrainee();

    DB::connection('certification')->table('certificates')->insert([
        'id' => uuid(70)->toString(),
        'number' => 'CERT-2026-000123',
        'learner_id' => (string) $trainee->getKey(),
        'learner_name' => 'Anna de Vries',
        'course_id' => uuid(2)->toString(),
        'course_title' => 'EHBO voor de praktijk',
        'issued_at' => '2026-02-01 09:00:00',
    ]);

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-certificaten')
        ->assertOk()
        ->assertSee('CERT-2026-000123')
        ->assertSee('EHBO voor de praktijk')
        ->assertSee('/certificates/CERT-2026-000123', false)
        ->assertDontSee(__('trainee.certificates.revoked'))
        // Its own tab, so the list the trainee came from is still there when they close
        // it: the page is something they hand to somebody, not a page they read and leave.
        ->assertSee('target="_blank"', false)
        ->assertSee('rel="noopener noreferrer"', false)
        ->assertSee(__('trainee.certificates.new_tab'))
        // The mark that says "a new tab" is a drawing from the shell's sprite now, not
        // the character ↗: a font decided the size, the weight and the colour of that
        // arrow, and the design audit's icon rule puts every mark a control shows in the
        // sprite (spec, "Icons instead of text labels").
        ->assertSee('data-icon="external"', false);
});

it('keeps a revoked certificate in the list and says it was revoked', function (): void {
    $trainee = aTrainee();

    DB::connection('certification')->table('certificates')->insert([
        'id' => uuid(70)->toString(),
        'number' => 'CERT-2026-000123',
        'learner_id' => (string) $trainee->getKey(),
        'learner_name' => 'Anna de Vries',
        'course_id' => uuid(2)->toString(),
        'course_title' => 'EHBO voor de praktijk',
        'issued_at' => '2026-02-01 09:00:00',
        'revoked_at' => '2026-03-01 09:00:00',
        'revoke_reason' => 'Fraude',
    ]);

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-certificaten')
        ->assertOk()
        ->assertSee('CERT-2026-000123')
        ->assertSee(__('trainee.certificates.revoked'));
});

it('shows nobody else their certificates', function (): void {
    $anna = aTrainee('anna@example.com');
    $bob = aTrainee('bob@example.com');

    DB::connection('certification')->table('certificates')->insert([
        'id' => uuid(70)->toString(),
        'number' => 'CERT-2026-000123',
        'learner_id' => (string) $anna->getKey(),
        'learner_name' => 'Anna de Vries',
        'course_id' => uuid(2)->toString(),
        'course_title' => 'EHBO voor de praktijk',
        'issued_at' => '2026-02-01 09:00:00',
    ]);

    $this->actingAs($bob, 'trainee')
        ->get('/mijn-certificaten')
        ->assertOk()
        ->assertDontSee('CERT-2026-000123');
});

it('routes a trainee nowhere near the panel', function (): void {
    $trainee = aTrainee();

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen')
        ->assertOk()
        ->assertDontSee('/admin', false);
});

it('speaks English when the trainee switches language, and remembers it', function (): void {
    $trainee = aTrainee();

    $this->actingAs($trainee, 'trainee')
        ->post('/preferences/locale', ['locale' => 'en'])
        ->assertRedirect();

    $this->actingAs($trainee, 'trainee')
        ->withCookie(VisitorPreferences::LOCALE_COOKIE, 'en')
        ->get('/mijn-cursussen')
        ->assertOk()
        ->assertSee('My courses')
        ->assertSee('You have no course yet.');
});
