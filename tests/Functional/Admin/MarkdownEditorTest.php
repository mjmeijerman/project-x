<?php

declare(strict_types=1);

use App\Filament\Resources\CourseResource\Pages\ViewCourse;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Vakproef\Catalog\Infrastructure\Persistence\CourseLessonRecord;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;

/*
 * The two-mode long-text editor, from the panel an admin uses.
 *
 * The author asked for text entry that switches between markdown and a visual editor with
 * buttons for styling, code and links, with the markdown rendered. What these tests hold
 * down: markdown stays the stored format, the preview is the learner's renderer, the mode
 * is a per-admin memory, and a body the visual editor would silently damage is refused
 * instead of opened.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptySharedSchema();
    emptyCatalogSchema();
    emptyEnrollmentSchema();

    Filament::setCurrentPanel('admin');

    session()->forget('panel.text-mode');

    $this->admin = anAdmin();
});

function editorCourse(): CourseRecord
{
    DB::connection('catalog')->table('courses')->insert([
        'id' => uuid(1)->toString(),
        'code' => 'EHBO-1',
        'title' => 'EHBO voor de praktijk',
        'status' => 'draft',
        'version' => 1,
        'created_at' => '2026-01-01 09:00:00',
    ]);

    return CourseRecord::query()->findOrFail(uuid(1)->toString());
}

function editorLesson(CourseRecord $course, string $nl, string $en = 'EN'): CourseLessonRecord
{
    DB::connection('catalog')->table('course_lessons')->insert([
        'id' => uuid(10)->toString(),
        'course_id' => $course->id,
        'title' => 'Reanimatie',
        'position' => 1,
    ]);

    DB::connection('catalog')->table('catalog_translations')->insert([
        [
            'id' => 1,
            'entity_type' => 'lesson',
            'entity_id' => uuid(10)->toString(),
            'field' => 'body',
            'locale' => 'nl',
            'value' => $nl,
        ],
        [
            'id' => 2,
            'entity_type' => 'lesson',
            'entity_id' => uuid(10)->toString(),
            'field' => 'body',
            'locale' => 'en',
            'value' => $en,
        ],
    ]);

    return CourseLessonRecord::query()->findOrFail(uuid(10)->toString());
}

function editorStoredBody(string $locale = 'nl'): ?string
{
    $value = DB::connection('catalog')->table('catalog_translations')
        ->where('entity_type', 'lesson')
        ->where('entity_id', uuid(10)->toString())
        ->where('field', 'body')
        ->where('locale', $locale)
        ->value('value');

    return is_string($value) ? $value : null;
}

it('opens on markdown, with the preview beside it and the visual editor closed', function (): void {
    $course = editorCourse();
    editorLesson($course, "## Opdrachten\n\n```bash\nphp -v\n```");

    Livewire::actingAs($this->admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->mountAction('lessonContent')
        ->assertActionDataSet(['body_nl_mode' => 'markdown'])
        ->assertSchemaComponentVisible('body_nl')
        // The preview is server-rendered by App\Support\Markdown: the class the learner
        // page renders through, so a body cannot look one way here and another way there.
        ->assertSchemaComponentVisible('body_nl_preview')
        ->assertSchemaComponentHidden('body_nl_visual')
        ->assertSchemaComponentHidden('body_nl_refusal');
});

it('remembers the mode per admin, not per field', function (): void {
    $course = editorCourse();
    editorLesson($course, 'Dertig keer drukken.');

    Livewire::actingAs($this->admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->mountAction('lessonContent')
        ->setActionData(['body_nl_mode' => 'visueel'])
        ->assertSchemaComponentVisible('body_nl_visual')
        ->assertSchemaComponentHidden('body_nl');

    expect(session('panel.text-mode'))->toBe('visueel');

    // Another long text, in another modal, opens in the same mode: a preference, not a
    // choice somebody has to make again on every field.
    Livewire::actingAs($this->admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->mountAction('courseContent')
        ->assertActionDataSet(['summary_nl_mode' => 'visueel'])
        ->assertSchemaComponentVisible('summary_nl_visual');
});

it('stores what the visual editor holds as markdown', function (): void {
    $course = editorCourse();
    editorLesson($course, 'Dertig keer drukken.');

    Livewire::actingAs($this->admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('lessonContent', data: [
            'lesson_id' => uuid(10)->toString(),
            'title_nl' => 'Reanimatie',
            'title_en' => 'Resuscitation',
            'minutes' => 25,
            'body_nl_mode' => 'visueel',
            'body_nl_visual' => '<h2>Kop</h2><p><strong>vet</strong> en <em>schuin</em></p><ul><li>een</li><li>twee</li></ul>',
            'body_en' => 'Thirty compressions.',
        ])
        ->assertHasNoActionErrors();

    // Markdown is what is stored, whichever mode typed it: the body reads the same in the
    // textarea tomorrow, and the renderer never sees a tag.
    expect(editorStoredBody())->toBe("## Kop\n\n**vet** en *schuin*\n\n- een\n- twee");
});

it('refuses visueel for text it cannot keep, and says so in one sentence', function (): void {
    $course = editorCourse();
    editorLesson($course, "Kijk naar de kaart.\n\n<div class=\"kaart\">inzet</div>");

    Livewire::actingAs($this->admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->mountAction('lessonContent')
        ->setActionData(['body_nl_mode' => 'visueel'])
        // The editor is not opened on a body it would already have lost something from.
        ->assertSchemaComponentVisible('body_nl_refusal')
        ->assertSchemaComponentHidden('body_nl_visual');

    // The sentence is the product's, so it is pinned letter for letter.
    expect(__('catalog.visual_refused'))
        ->toBe('Deze tekst bevat opmaak die de visuele editor niet kan bewaren — bewerk hem als Markdown');

    // Saving with the switch left on Visueel loses nothing: the source is what is stored,
    // character for character, even though the editor that would have replaced it never
    // opened.
    Livewire::actingAs($this->admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('lessonContent', data: [
            'lesson_id' => uuid(10)->toString(),
            'title_nl' => 'Reanimatie',
            'title_en' => 'Resuscitation',
            'body_nl_mode' => 'visueel',
            'body_nl_visual' => '<p>iets anders</p>',
            'body_en' => 'Thirty compressions.',
        ])
        ->assertHasNoActionErrors();

    expect(editorStoredBody())->toBe("Kijk naar de kaart.\n\n<div class=\"kaart\">inzet</div>");
});

it('carries the text from one mode to the other when the author switches', function (): void {
    $course = editorCourse();
    editorLesson($course, "## Opdrachten\n\nDertig keer drukken.");

    // Markdown to visueel: the editor opens on what the textarea says right now, not on
    // whatever the page was loaded with.
    Livewire::actingAs($this->admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->mountAction('lessonContent')
        ->setActionData(['body_nl' => "## Opdrachten\n\nVijf keer drukken."])
        ->setActionData(['body_nl_mode' => 'visueel'])
        ->assertActionDataSet(['body_nl_visual' => '<h2>Opdrachten</h2><p>Vijf keer drukken.</p>'])
        ->setActionData(['body_nl_visual' => '<h2>Opdrachten</h2><p>Zes keer drukken.</p>'])
        ->setActionData(['body_nl_mode' => 'markdown'])
        // ... and back again: the sentence typed in the editor is in the textarea before
        // the author saves, so leaving the mode is not a way to lose it.
        ->assertActionDataSet(['body_nl' => "## Opdrachten\n\nZes keer drukken."]);
});

it('keeps inline code a code span in both modes, byte for byte', function (): void {
    $course = editorCourse();
    editorLesson($course, 'Typ `php artisan migrate` in de terminal.');

    Livewire::actingAs($this->admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->mountAction('lessonContent')
        ->setActionData(['body_nl_mode' => 'visueel'])
        // The mark the visual editor has to show: one element, not text between
        // backticks. The toolbar's code button writes the same mark.
        ->assertActionDataSet(['body_nl_visual' => '<p>Typ <code>php artisan migrate</code> in de terminal.</p>'])
        ->setActionData(['body_nl_mode' => 'markdown'])
        ->assertActionDataSet(['body_nl' => 'Typ `php artisan migrate` in de terminal.']);
});

it('refuses a body that renders to nothing in both modes', function (): void {
    $course = editorCourse();
    editorLesson($course, 'Dertig keer drukken.');

    // Markdown mode: a line of syntax is not a lesson.
    Livewire::actingAs($this->admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('lessonContent', data: [
            'lesson_id' => uuid(10)->toString(),
            'title_nl' => 'Reanimatie',
            'title_en' => 'Resuscitation',
            'body_nl' => '#',
            'body_en' => 'Thirty compressions.',
        ])
        ->assertHasActionErrors(['body_nl']);

    // Visueel mode: the conversion is the check, and it finds nothing to store either.
    Livewire::actingAs($this->admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('lessonContent', data: [
            'lesson_id' => uuid(10)->toString(),
            'title_nl' => 'Reanimatie',
            'title_en' => 'Resuscitation',
            'body_nl_mode' => 'visueel',
            'body_nl_visual' => '<h2></h2>',
            'body_en' => 'Thirty compressions.',
        ])
        ->assertHasActionErrors(['body_nl_visual']);

    // Neither attempt touched the stored body.
    expect(editorStoredBody())->toBe('Dertig keer drukken.');
});
