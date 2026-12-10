<?php

declare(strict_types=1);

use App\Filament\Resources\CourseResource\Pages\ViewCourse;
use App\Filament\Support\QuestionSheet;
use App\Models\AdminUser;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Shared\Domain\Id;

/*
 * Question authoring in the panel: a lesson's quiz and the course's final exam.
 *
 * The screen is one set at a time - create, edit, remove, reorder - and every write is an
 * intent event. A submission carries the state the form was filled with, exactly like a
 * browser sends it back, so each test starts from what the panel shows and submits a
 * changed version of it. What is read back is what the projector and the learner get:
 * rows in the catalog tables, one right answer per question, positions without gaps.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyCatalogSchema();
    emptyEnrollmentSchema();

    Filament::setCurrentPanel('admin');
});

function questionCourse(): CourseRecord
{
    DB::connection('catalog')->table('courses')->insert([
        'id' => uuid(1)->toString(),
        'code' => 'EHBO-1',
        'title' => 'EHBO voor de praktijk',
        'status' => 'draft',
        'version' => 1,
        'created_at' => '2026-01-01 09:00:00',
    ]);

    foreach ([10, 11] as $position => $lesson) {
        DB::connection('catalog')->table('course_lessons')->insert([
            'id' => uuid($lesson)->toString(),
            'course_id' => uuid(1)->toString(),
            'title' => 'Les '.($position + 1),
            'position' => $position + 1,
        ]);
    }

    return CourseRecord::query()->findOrFail(uuid(1)->toString());
}

/**
 * A row the admin just added: no ids yet, two answers, the first one right.
 *
 * @return array<string, mixed>
 */
function newRow(string $prompt): array
{
    return [
        'prompt_nl' => $prompt,
        'prompt_en' => 'EN: '.$prompt,
        'explanation_nl' => 'Uitleg bij '.$prompt,
        'explanation_en' => 'Explanation of '.$prompt,
        'options' => [
            ['label_nl' => 'Goed', 'label_en' => 'Right', 'correct' => true],
            ['label_nl' => 'Fout', 'label_en' => 'Wrong', 'correct' => false],
        ],
    ];
}

/**
 * The state the action opens with: what the panel stored for this set.
 *
 * @return array<string, mixed>
 */
function openedSheet(CourseRecord $course, string $owner): array
{
    $defaults = app(QuestionSheet::class)->defaults(Id::fromString($course->id), $owner);

    return ['owner' => $owner, 'pass_mark' => $defaults['pass_mark'], 'questions' => $defaults['questions']];
}

/**
 * Submits the form, on a fresh page: that is a reopened action, not a second click on
 * the one already open.
 *
 * @param  array<string, mixed>  $data
 * @return Testable<ViewCourse>
 */
function saveSheet(AdminUser $admin, CourseRecord $course, array $data): Testable
{
    /** @var Testable<ViewCourse> $page */
    $page = Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('questions', data: $data);

    return $page;
}

/**
 * The stored questions of a set, in the order the learner will be asked them.
 *
 * @return array<int, stdClass>
 */
function storedQuestions(string $ownerType, string $ownerId): array
{
    $set = DB::connection('catalog')->table('catalog_question_sets')
        ->where('owner_type', $ownerType)
        ->where('owner_id', $ownerId)
        ->first();

    if ($set === null) {
        return [];
    }

    return DB::connection('catalog')->table('catalog_questions')
        ->where('set_id', $set->id)
        ->orderBy('position')
        ->get()
        ->all();
}

/** The Dutch text of one field of a row in catalog_translations. */
function translatedValue(string $entityType, string $entityId, string $field, string $locale = 'nl'): ?string
{
    $value = DB::connection('catalog')->table('catalog_translations')
        ->where('entity_type', $entityType)
        ->where('entity_id', $entityId)
        ->where('field', $field)
        ->where('locale', $locale)
        ->value('value');

    return $value === null ? null : (string) $value;
}

it('authors the quiz of a lesson in both languages through the panel', function (): void {
    $admin = anAdmin();
    $course = questionCourse();

    saveSheet($admin, $course, ['owner' => uuid(10)->toString(), 'questions' => [
        newRow('Wat doe je eerst?'),
        newRow('Hoe vaak per minuut?'),
        newRow('Wanneer stop je?'),
    ]])->assertHasNoActionErrors();

    $stored = storedQuestions('lesson', uuid(10)->toString());

    expect($stored)->toHaveCount(3)
        ->and(array_map(static fn (object $row): int => (int) $row->position, $stored))->toBe([1, 2, 3])
        ->and(DB::connection('catalog')->table('catalog_question_options')->count())->toBe(6)
        ->and(DB::connection('catalog')->table('catalog_outbox_messages')->pluck('event_name'))
        ->toContain('catalog.question_set_changed');

    // The right answer is marked once per question, and it is the answer the form marked.
    foreach ($stored as $question) {
        $correct = DB::connection('catalog')->table('catalog_question_options')
            ->where('id', $question->correct_option_id)
            ->firstOrFail();

        expect((int) $correct->position)->toBe(1)
            ->and(translatedValue('question_option', (string) $correct->id, 'label'))->toBe('Goed');
    }

    // Reopening the screen shows the set that was just written, in the same order.
    $defaults = app(QuestionSheet::class)->defaults(Id::fromString($course->id), uuid(10)->toString());

    expect($defaults['questions'])->toHaveCount(3)
        ->and($defaults['questions'][0]['prompt_nl'])->toBe('Wat doe je eerst?')
        ->and($defaults['questions'][0]['options'][0]['correct'])->toBeTrue()
        ->and($defaults['questions'][2]['prompt_en'])->toBe('EN: Wanneer stop je?')
        ->and($defaults['pass_mark'])->toBeNull();
});

it('refuses two right answers and writes nothing at all', function (): void {
    $admin = anAdmin();
    $course = questionCourse();

    $page = saveSheet($admin, $course, ['owner' => uuid(10)->toString(), 'questions' => [
        ['prompt_nl' => 'Wat doe je eerst?', 'prompt_en' => 'What first?', 'explanation_nl' => 'Uitleg', 'explanation_en' => 'Explanation', 'options' => [
            ['label_nl' => 'Veiligheid', 'label_en' => 'Safety', 'correct' => true],
            ['label_nl' => 'Bellen', 'label_en' => 'Call', 'correct' => true],
        ]],
    ]]);

    $page->assertHasActionErrors();

    expect($page->instance()->getErrorBag()->all())->toContain(__('catalog.question_needs_one_correct'))
        ->and(DB::connection('catalog')->table('catalog_questions')->count())->toBe(0)
        ->and(DB::connection('catalog')->table('catalog_question_sets')->count())->toBe(0);
});

it('refuses a question with a single answer before anything is written', function (): void {
    $admin = anAdmin();
    $course = questionCourse();

    $page = saveSheet($admin, $course, ['owner' => uuid(10)->toString(), 'questions' => [
        ['prompt_nl' => 'Wat doe je eerst?', 'prompt_en' => 'What first?', 'explanation_nl' => 'Uitleg', 'explanation_en' => 'Explanation', 'options' => [
            ['label_nl' => 'Veiligheid', 'label_en' => 'Safety', 'correct' => true],
        ]],
    ]]);

    $page->assertHasActionErrors();

    expect(DB::connection('catalog')->table('catalog_questions')->count())->toBe(0)
        ->and(DB::connection('catalog')->table('catalog_question_options')->count())->toBe(0);
});

it('changes the text of a question in place, keeping its id and its place', function (): void {
    $admin = anAdmin();
    $course = questionCourse();

    saveSheet($admin, $course, ['owner' => uuid(10)->toString(), 'questions' => [
        newRow('Wat doe je eerst?'),
        newRow('Hoe vaak per minuut?'),
    ]])->assertHasNoActionErrors();

    $before = storedQuestions('lesson', uuid(10)->toString());

    $sheet = openedSheet($course, uuid(10)->toString());
    $sheet['questions'][1]['prompt_nl'] = 'Hoeveel compressies per minuut?';

    saveSheet($admin, $course, $sheet)->assertHasNoActionErrors();

    $after = storedQuestions('lesson', uuid(10)->toString());

    expect($after)->toHaveCount(2)
        ->and($after[1]->id)->toBe($before[1]->id)
        ->and((int) $after[1]->position)->toBe(2)
        ->and(translatedValue('question', (string) $before[1]->id, 'prompt'))->toBe('Hoeveel compressies per minuut?')
        ->and(translatedValue('question', (string) $before[1]->id, 'prompt', 'en'))->toBe('EN: Hoe vaak per minuut?')
        ->and(DB::connection('catalog')->table('catalog_question_options')->count())->toBe(4);
});

it('takes a question out and closes the gap in the positions', function (): void {
    $admin = anAdmin();
    $course = questionCourse();

    saveSheet($admin, $course, ['owner' => uuid(10)->toString(), 'questions' => [
        newRow('Een'),
        newRow('Twee'),
        newRow('Drie'),
    ]])->assertHasNoActionErrors();

    $before = storedQuestions('lesson', uuid(10)->toString());

    $sheet = openedSheet($course, uuid(10)->toString());
    unset($sheet['questions'][1]);
    $sheet['questions'] = array_values($sheet['questions']);

    saveSheet($admin, $course, $sheet)->assertHasNoActionErrors();

    $after = storedQuestions('lesson', uuid(10)->toString());

    expect($after)->toHaveCount(2)
        ->and(array_map(static fn (object $row): string => (string) $row->id, $after))
        ->toBe([(string) $before[0]->id, (string) $before[2]->id])
        ->and(array_map(static fn (object $row): int => (int) $row->position, $after))->toBe([1, 2])
        // The removed question takes its two answers with it.
        ->and(DB::connection('catalog')->table('catalog_question_options')->count())->toBe(4);
});

it('puts the questions in the order the form showed them', function (): void {
    $admin = anAdmin();
    $course = questionCourse();

    saveSheet($admin, $course, ['owner' => uuid(10)->toString(), 'questions' => [
        newRow('Een'),
        newRow('Twee'),
        newRow('Drie'),
    ]])->assertHasNoActionErrors();

    $before = storedQuestions('lesson', uuid(10)->toString());

    $sheet = openedSheet($course, uuid(10)->toString());
    $sheet['questions'] = [$sheet['questions'][2], $sheet['questions'][0], $sheet['questions'][1]];

    saveSheet($admin, $course, $sheet)->assertHasNoActionErrors();

    $after = storedQuestions('lesson', uuid(10)->toString());

    expect(array_map(static fn (object $row): string => (string) $row->id, $after))
        ->toBe([(string) $before[2]->id, (string) $before[0]->id, (string) $before[1]->id])
        ->and(array_map(static fn (object $row): int => (int) $row->position, $after))->toBe([1, 2, 3]);
});

it('configures the exam with a pass mark, and leaves a lesson quiz without one', function (): void {
    $admin = anAdmin();
    $course = questionCourse();

    saveSheet($admin, $course, ['owner' => 'exam', 'pass_mark' => 70, 'questions' => [
        newRow('Wat is de hulpverleningsketen?'),
        newRow('Wanneer start je reanimatie?'),
    ]])->assertHasNoActionErrors();

    expect(storedQuestions('course', $course->id))->toHaveCount(2)
        ->and((int) DB::connection('catalog')->table('catalog_question_sets')
            ->where('owner_type', 'course')
            ->where('owner_id', $course->id)
            ->value('pass_mark'))->toBe(70)
        ->and(DB::connection('catalog')->table('catalog_outbox_messages')->pluck('event_name'))
        ->toContain('catalog.question_set_changed');

    // A lesson quiz has no pass mark at all: only the final exam of a course has one.
    saveSheet($admin, $course, ['owner' => uuid(10)->toString(), 'questions' => [newRow('Een')]])
        ->assertHasNoActionErrors();

    expect(DB::connection('catalog')->table('catalog_question_sets')
        ->where('owner_type', 'lesson')
        ->where('owner_id', uuid(10)->toString())
        ->value('pass_mark'))->toBeNull();
});
