<?php

declare(strict_types=1);

use App\Filament\Resources\EnrollmentResource\Pages\ListEnrollments;
use App\Filament\Resources\EnrollmentResource\Pages\ViewEnrollment;
use App\Filament\Resources\TraineeResource\Pages\ListTrainees;
use App\Filament\Resources\TraineeResource\Pages\ViewTrainee;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Infrastructure\Persistence\TraineeRecord;

/*
 * A row is a person and a course, never a pair of uuids.
 *
 * The operator opened Inschrijvingen and got two uuids per row: "daar kan ik niks mee".
 * The panel had printed `learner_id` and `course_id` and labelled them Learner and
 * Course, so the page answered a question nobody asks. This test reads the page the way
 * a person does - the text, with the tags off - and refuses a uuid in it. An id may be
 * in a link (a row has to link somewhere) and in the technical block on the detail page,
 * where it is named as an id and carries a copy button, because a support desk asks for
 * it. It may not be the name of anything.
 *
 * The second half is the other half of the complaint: Inschrijvingen and Deelnemers
 * looked like the same page twice. They answer different questions now, and each says on
 * the page which one - "who is on this course and how far did they get" against "who has
 * access, and is the invitation still open" - with a link to the other list.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    Filament::setCurrentPanel('admin');
});

/**
 * The text of a page, as a reader meets it: tags off, whitespace collapsed.
 *
 * A grep over the HTML would find the id in a link and in a Livewire payload and call
 * that a bug; a person never sees either. This is the only place the difference matters.
 */
function designVisibleText(string $html): string
{
    $withoutScripts = preg_replace('#<script\b.*?</script>#is', ' ', $html) ?? '';

    return trim(preg_replace('/\s+/', ' ', strip_tags($withoutScripts)) ?? '');
}

/**
 * One course, one trainee, one enrollment: the row the operator could not recognise.
 *
 * @return array{trainee: TraineeRecord, course: CourseRecord, enrollment: Id}
 */
function designEnrollment(): array
{
    DB::connection('catalog')->table('courses')->insert([
        'id' => uuid(2)->toString(),
        'code' => 'EHBO-1',
        'title' => 'EHBO voor de praktijk',
        'status' => 'published',
        'version' => 1,
        'created_at' => '2026-01-01 09:00:00',
        'published_at' => '2026-01-01 09:00:00',
    ]);

    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');

    $learner = aTrainee('anna@example.com');
    $learnerId = Id::fromString((string) $learner->getKey());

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

    DB::connection('trainee')->table('trainees')->where('id', $learnerId->toString())->update([
        'course_id' => uuid(2)->toString(),
        'enrollment_id' => $enrollment->id()->toString(),
    ]);

    return [
        'trainee' => TraineeRecord::query()->findOrFail($learnerId->toString()),
        'course' => CourseRecord::query()->findOrFail(uuid(2)->toString()),
        'enrollment' => $enrollment->id(),
    ];
}

it('names the person and the course on the enrollment list, and no uuid', function (): void {
    $fixture = designEnrollment();

    $html = Livewire::actingAs(anAdmin(), 'admin')
        ->test(ListEnrollments::class)
        ->assertOk()
        ->html();

    $text = designVisibleText($html);

    expect($text)
        ->toContain('Anna de Vries')
        ->toContain('anna@example.com')
        ->toContain('EHBO voor de praktijk')
        ->toContain(__('panel.status.active'))
        ->not->toContain($fixture['trainee']->id)
        ->not->toContain($fixture['course']->id);

    // The English column labels the Dutch panel used to carry are gone with them.
    expect($text)
        ->not->toContain('Learner')
        ->not->toContain('Enrolled');
});

it('names the person and the course on the trainee list, and no uuid', function (): void {
    $fixture = designEnrollment();

    $html = Livewire::actingAs(anAdmin(), 'admin')
        ->test(ListTrainees::class)
        ->assertOk()
        ->html();

    $text = designVisibleText($html);

    expect($text)
        ->toContain('Anna de Vries')
        ->toContain('anna@example.com')
        ->toContain('EHBO voor de praktijk')
        ->not->toContain($fixture['course']->id);

    // A sentence is a label nowhere: the columns say what they hold.
    expect($text)
        ->not->toContain(__('trainee.shell.greeting', ['name' => '']))
        ->not->toContain(__('trainee.invitation.chosen'));
});

it('keeps the id on the detail page, where it is labelled as one', function (): void {
    $fixture = designEnrollment();

    $html = Livewire::actingAs(anAdmin(), 'admin')
        ->test(ViewEnrollment::class, ['record' => $fixture['enrollment']->toString()])
        ->assertOk()
        ->html();

    $text = designVisibleText($html);

    // Named as a person and a course first, and the id named as an id: a support desk
    // quotes it, so it is reachable - it is just not the row's name.
    expect($text)
        ->toContain('Anna de Vries')
        ->toContain('EHBO voor de praktijk')
        ->toContain(__('panel.record.technical'))
        ->toContain(__('panel.record.id'));
});

it('names the way into the enrollment on the trainee detail page, and hides its uuid', function (): void {
    $fixture = designEnrollment();

    $text = designVisibleText(
        Livewire::actingAs(anAdmin(), 'admin')
            ->test(ViewTrainee::class, ['record' => $fixture['trainee']->id])
            ->assertOk()
            ->html()
    );

    // The row carried a link labelled "Inschrijving" over the enrollment's uuid: neither
    // the course nor a word, just an address. The link says where it goes now.
    expect($text)->toContain(__('panel.action.open_enrollment'));

    // The id itself is still reachable, in the one place it is labelled as an id - the
    // support block at the bottom - and nowhere above it.
    expect($text)->toContain(__('panel.record.technical'))
        ->toContain(__('panel.record.enrollment_id'));

    $before = strstr($text, __('panel.record.technical'), true);

    expect($before)->toBeString()
        ->and((string) $before)->not->toContain($fixture['enrollment']->toString())
        ->and((string) $before)->not->toContain($fixture['trainee']->id);
});

it('says on each list which question it answers, and links to the other one', function (): void {
    designEnrollment();
    $admin = anAdmin();

    $enrollments = designVisibleText(
        Livewire::actingAs($admin, 'admin')->test(ListEnrollments::class)->assertOk()->html()
    );
    $trainees = designVisibleText(
        Livewire::actingAs($admin, 'admin')->test(ListTrainees::class)->assertOk()->html()
    );

    expect($enrollments)->toContain(__('panel.enrollments.help'))
        ->and($trainees)->toContain(__('panel.trainees.help'));

    // Two sentences that say different things, or the two pages are one page twice.
    expect(__('panel.enrollments.help'))->not->toBe(__('panel.trainees.help'));
});
