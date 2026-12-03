<?php

declare(strict_types=1);

use App\Filament\Resources\CourseResource\Pages\ViewCourse;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Support\Outbox;
use Vakproef\Catalog\Infrastructure\Persistence\CourseLessonRecord;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;

/*
 * Everything a learner reads is authored in the panel, per locale, and every write is an
 * intent event. These tests go through the page an admin actually uses, then read the
 * result the way the seed and the learner do.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptySharedSchema();
    emptyCatalogSchema();
    emptyEnrollmentSchema();

    Filament::setCurrentPanel('admin');
});

function panelCourse(string $code = 'EHBO-1'): CourseRecord
{
    DB::connection('catalog')->table('courses')->insert([
        'id' => uuid(1)->toString(),
        'code' => $code,
        'title' => 'EHBO voor de praktijk',
        'status' => 'draft',
        'version' => 1,
        'created_at' => '2026-01-01 09:00:00',
    ]);

    return CourseRecord::query()->findOrFail(uuid(1)->toString());
}

it('writes the course text in both languages through the panel', function (): void {
    $admin = anAdmin();
    $course = panelCourse();

    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('courseContent', data: [
            'title_nl' => 'EHBO voor de praktijk',
            'summary_nl' => 'Leer reanimeren.',
            'title_en' => 'First aid in practice',
            'summary_en' => 'Learn to resuscitate.',
        ])
        ->assertHasNoActionErrors();

    expect(DB::connection('catalog')->table('catalog_translations')
        ->where('entity_type', 'course')
        ->where('entity_id', $course->id)
        ->count())->toBe(4)
        ->and(DB::connection('catalog')->table('catalog_outbox_messages')->pluck('event_name'))
        ->toContain('catalog.content_translated');
});

it('writes a lesson body, its duration, and keeps the lesson list in step', function (): void {
    $admin = anAdmin();
    $course = panelCourse();

    DB::connection('catalog')->table('course_lessons')->insert([
        'id' => uuid(10)->toString(),
        'course_id' => $course->id,
        'title' => 'Reanimatie',
        'position' => 1,
    ]);

    $lesson = CourseLessonRecord::query()->findOrFail(uuid(10)->toString());

    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('lessonContent', data: [
            'lesson_id' => $lesson->id,
            'title_nl' => 'Reanimatie',
            'body_nl' => 'Dertig keer drukken, twee keer beademen.',
            'title_en' => 'Resuscitation',
            'body_en' => 'Thirty compressions, two breaths.',
            'minutes' => 25,
        ])
        ->assertHasNoActionErrors();

    $bodies = DB::connection('catalog')->table('catalog_translations')
        ->where('entity_type', 'lesson')
        ->where('entity_id', $lesson->id)
        ->where('field', 'body')
        ->pluck('value', 'locale');

    expect($bodies)->toHaveCount(2)
        ->and((string) $bodies['nl'])->toBe('Dertig keer drukken, twee keer beademen.')
        ->and((int) DB::connection('catalog')->table('course_lessons')->where('id', $lesson->id)->value('minutes'))->toBe(25);
});

it('refuses a blank translation instead of storing an empty body', function (): void {
    $admin = anAdmin();
    $course = panelCourse();

    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('courseContent', data: [
            'title_nl' => 'EHBO voor de praktijk',
            'summary_nl' => '   ',
            'title_en' => 'First aid in practice',
            'summary_en' => 'Learn to resuscitate.',
        ])
        ->assertHasActionErrors(['summary_nl']);

    // The domain refuses a blank value, so the refusal names the field and no summary in
    // Dutch is stored - a course cannot be half-written in a language nobody typed.
    expect(DB::connection('catalog')->table('catalog_translations')
        ->where('entity_id', $course->id)
        ->where('field', 'summary')
        ->where('locale', 'nl')
        ->count())->toBe(0);
});

/*
 * The defect this pins: the Lestekst modal opened with an empty lesson dropdown and empty
 * fields, so an admin chose a lesson and saw nothing to edit. The modal now opens on the
 * first lesson with its stored text, and picking another lesson loads that lesson's text
 * in the same request - the same pattern the Vragen modal right below it already used.
 */
it('opens on the first lesson, loads the lesson that is picked, and the learner reads what was saved', function (): void {
    $admin = anAdmin();
    $course = panelCourse();

    foreach ([[uuid(10), 'Reanimatie', 1], [uuid(11), 'De hulpverleningsketen', 2]] as [$lessonId, $title, $position]) {
        DB::connection('catalog')->table('course_lessons')->insert([
            'id' => $lessonId->toString(),
            'course_id' => $course->id,
            'title' => $title,
            'position' => $position,
        ]);
    }

    foreach ([[uuid(10), 'Reanimatie', 'Dertig keer drukken, twee keer beademen.'], [uuid(11), 'De hulpverleningsketen', 'Vijf stappen achter elkaar.']] as [$lessonId, $title, $body]) {
        Livewire::actingAs($admin, 'admin')
            ->test(ViewCourse::class, ['record' => $course->id])
            ->callAction('lessonContent', data: [
                'lesson_id' => $lessonId->toString(),
                'title_nl' => $title,
                'body_nl' => $body,
                'title_en' => 'EN: '.$title,
                'body_en' => 'EN: '.$body,
                'minutes' => 15,
            ])
            ->assertHasNoActionErrors();
    }

    // Relayed before the edit below, on purpose: the relay publishes in `occurred_at`
    // order at one-second resolution, so two writes to the same field inside the same
    // second have no defined order. Draining here states the test's own order instead of
    // relying on one the outbox does not promise.
    Outbox::drain('catalog:outbox:relay');

    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->mountAction('lessonContent')
        // The modal opens on the first lesson, text and all: no empty form, no dead click.
        ->assertActionDataSet([
            'lesson_id' => uuid(10)->toString(),
            'title_nl' => 'Reanimatie',
            'body_nl' => 'Dertig keer drukken, twee keer beademen.',
        ])
        // Picking the second lesson fills the fields without any other interaction.
        ->setActionData(['lesson_id' => uuid(11)->toString()])
        ->assertActionDataSet([
            'lesson_id' => uuid(11)->toString(),
            'title_nl' => 'De hulpverleningsketen',
            'body_nl' => 'Vijf stappen achter elkaar.',
        ])
        ->setActionData(['body_nl' => 'Vijf stappen, in deze volgorde.'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    // The learner reads the edited body, through the projection the catalog outbox fills.
    seedCourseCurriculum(uuid(1), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');
    Outbox::drain('catalog:outbox:relay');

    $trainee = aTrainee();

    app(EnrollmentRepository::class)->save(Enrollment::enroll(
        uuid(3),
        Id::fromString((string) $trainee->getKey()),
        learnerName(),
        uuid(1),
        [uuid(10), uuid(11)],
        [],
        at('2026-01-01 09:00:00'),
    ));

    expect(DB::connection('enrollment')->table('enrollment_lesson_content')->get()->all())->toHaveCount(2);

    $this->actingAs($trainee, 'trainee')
        // The body of a lesson is on that lesson's page since PR 19d, not on the course.
        ->get('/mijn-cursussen/'.uuid(1)->toString().'/les/1')
        ->assertOk()
        ->assertSee('Dertig keer drukken, twee keer beademen.');

    // The second lesson is closed until the first one is done, so the walk goes through it.
    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(1)->toString().'/lessen/'.uuid(10)->toString())
        ->assertRedirect();

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(1)->toString().'/les/2')
        ->assertOk()
        ->assertSee('Vijf stappen, in deze volgorde.')
        ->assertDontSee('Vijf stappen achter elkaar.');
});
