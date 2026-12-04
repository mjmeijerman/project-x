<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Enrollment\Domain\Checklist\ChecklistItemKey;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;

/*
 * The checklist on the page a trainee reads, end to end over HTTP.
 *
 * What has to be true: the task items of the body are real checkboxes with the item text
 * as their label, a tick is a form submit whose next page already shows it, an item the
 * author ticked starts ticked without a stored row, and a lesson that is not open yet
 * refuses the tick with the sentence the lesson page uses.
 *
 * The body the author wrote stays markdown; the boxes on the page are the learner's.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    // Two lessons: the first is open and carries the tasks, the second is behind it and
    // carries tasks of its own that nothing may tick yet.
    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');
    checklistContent();

    $this->trainee = aTrainee();

    $enrollment = Enrollment::enroll(
        uuid(3),
        Id::fromString((string) $this->trainee->getKey()),
        learnerName('Anna de Vries'),
        uuid(2),
        [uuid(10), uuid(11)],
        [],
        at('2026-01-01 09:00:00'),
    );

    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();
});

const CHECKLIST_TASKS = [
    'Handschoenen aantrekken',
    'De plek veilig stellen',
    '112 bellen',
];

/** The course content: a body with three tasks per lesson, one of them ticked by the author. */
function checklistContent(): void
{
    $now = '2026-01-01 09:00:00';

    DB::connection('enrollment')->table('enrollment_course_content')->updateOrInsert(
        ['course_id' => uuid(2)->toString()],
        [
            'title' => json_encode(['nl' => 'EHBO voor de praktijk', 'en' => 'First aid in practice']),
            'summary' => json_encode(['nl' => 'Een korte cursus.', 'en' => 'A short course.']),
            'version' => 1,
            'source_event_id' => uuid(950)->toString(),
            'updated_at' => $now,
        ],
    );

    foreach ([10 => 1, 11 => 2] as $lesson => $position) {
        $body = "## Opdrachten\n\nEen zin die blijft.\n\n"
            ."- [ ] Handschoenen aantrekken\n- [ ] De plek veilig stellen\n- [x] 112 bellen";

        DB::connection('enrollment')->table('enrollment_lesson_content')->updateOrInsert(
            ['course_id' => uuid(2)->toString(), 'lesson_id' => uuid($lesson)->toString()],
            [
                'minutes' => 20,
                'title' => json_encode(['nl' => 'Les '.$position, 'en' => 'Lesson '.$position]),
                'body' => json_encode(['nl' => $body, 'en' => $body]),
                'objectives' => json_encode(['nl' => '- Doel '.$position, 'en' => '- Goal '.$position]),
                'done_when' => json_encode(['nl' => '- Klaar als je dit kunt', 'en' => '- Done when you can']),
                'source_event_id' => uuid(960 + $position)->toString(),
                'updated_at' => $now,
            ],
        );
    }
}

function checklistLesson(int $position): string
{
    return '/mijn-cursussen/'.uuid(2)->toString().'/les/'.$position;
}

function checklistToggle(int $position, string $text): string
{
    return checklistLesson($position).'/checklist/'.ChecklistItemKey::fromText($text)->toString();
}

function checklistPageRows(): int
{
    return DB::connection('enrollment')->table('lesson_checklist_items')->count();
}

/**
 * The checkboxes of the checklist fieldset, as a screen reader meets them.
 *
 * @return list<array{text: string, checked: bool, labelled: bool}>
 */
function checklistInputs(string $html): array
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $xpath = new DOMXPath($document);
    $items = [];

    foreach ($xpath->query('//fieldset[contains(@class, "checklist")]//input[@type="checkbox"]') ?: [] as $node) {
        if (! $node instanceof DOMElement) {
            continue;
        }

        $label = checklistNode($xpath, '//label[@for="'.$node->getAttribute('id').'"]');

        $items[] = [
            'text' => $label === null ? '' : trim((string) preg_replace('/\s+/', ' ', $label->textContent)),
            'checked' => $node->hasAttribute('checked'),
            'labelled' => $label !== null,
        ];
    }

    return $items;
}

/** How many read-only boxes the rendered body still carries: none, for a top-level task list. */
function checklistBodyInputs(string $html): int
{
    $nodes = checklistXPath($html)->query('//div[contains(@class, "lesson-body")]//input');

    return $nodes === false ? 0 : $nodes->length;
}

function checklistLegend(string $html): string
{
    $legend = checklistNode(checklistXPath($html), '//fieldset[contains(@class, "checklist")]/legend');

    return $legend === null ? '' : trim($legend->textContent);
}

function checklistXPath(string $html): DOMXPath
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new DOMXPath($document);
}

/** The first element a query finds, or nothing: xpath answers false when it gives up. */
function checklistNode(DOMXPath $xpath, string $query): ?DOMElement
{
    $nodes = $xpath->query($query);
    $node = $nodes === false ? null : $nodes->item(0);

    return $node instanceof DOMElement ? $node : null;
}

it('shows the tasks of the body as real checkboxes, labelled with the item text', function (): void {
    $html = $this->actingAs($this->trainee, 'trainee')->get(checklistLesson(1))->assertOk()->getContent() ?: '';
    $inputs = checklistInputs($html);

    expect($inputs)->toHaveCount(3)
        ->and(array_column($inputs, 'text'))->toBe(CHECKLIST_TASKS)
        ->and(array_column($inputs, 'labelled'))->toBe([true, true, true]);

    // The group says what it is, in the lesson's own title.
    expect(checklistLegend($html))->toBe('Les 1');

    // The body is still there, and the tasks are not printed twice: the markdown box was
    // lifted out of it, so no read-only "[ ]" is left above the real ones.
    expect($html)->toContain('Een zin die blijft.')
        // Three boxes on the page and not six: the body's own list was lifted out, so the
        // tasks appear once, tickable, and no read-only copy stays behind in the text.
        ->and(checklistBodyInputs($html))->toBe(0);
});

it('renders the item the author ticked as ticked, without storing a row', function (): void {
    $html = $this->actingAs($this->trainee, 'trainee')->get(checklistLesson(1))->assertOk()->getContent() ?: '';

    expect(array_column(checklistInputs($html), 'checked'))->toBe([false, false, true])
        ->and(checklistPageRows())->toBe(0);
});

it('ticks an item and shows it on the page the submit lands on', function (): void {
    $this->actingAs($this->trainee, 'trainee')
        ->post(checklistToggle(1, 'Handschoenen aantrekken'), ['checked' => '1'])
        ->assertRedirect(checklistLesson(1));

    $html = $this->actingAs($this->trainee, 'trainee')->get(checklistLesson(1))->assertOk()->getContent() ?: '';

    expect(array_column(checklistInputs($html), 'checked'))->toBe([true, false, true])
        ->and(checklistPageRows())->toBe(1);
});

it('untickes the item the author ticked, because the learner wins', function (): void {
    $this->actingAs($this->trainee, 'trainee')
        ->post(checklistToggle(1, '112 bellen'))
        ->assertRedirect(checklistLesson(1));

    $html = $this->actingAs($this->trainee, 'trainee')->get(checklistLesson(1))->assertOk()->getContent() ?: '';

    expect(array_column(checklistInputs($html), 'checked'))->toBe([false, false, false])
        ->and(checklistPageRows())->toBe(1);
});

it('keeps the tick when the same form is submitted twice', function (): void {
    $this->actingAs($this->trainee, 'trainee')
        ->post(checklistToggle(1, 'De plek veilig stellen'), ['checked' => '1'])
        ->assertRedirect(checklistLesson(1));

    $this->actingAs($this->trainee, 'trainee')
        ->post(checklistToggle(1, 'De plek veilig stellen'), ['checked' => '1'])
        ->assertRedirect(checklistLesson(1));

    expect(checklistPageRows())->toBe(1);
});

it('refuses a tick on a lesson that is not open yet, in the lesson page sentence', function (): void {
    $this->actingAs($this->trainee, 'trainee')
        ->post(checklistToggle(2, '112 bellen'), ['checked' => '1'])
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString())
        // The sentence is the lesson page's own; the lesson it names is the curriculum's
        // shipped title, which is what the aggregate knows.
        ->assertSessionHasErrors(['checklist' => __('errors.lesson_out_of_order', ['lesson' => 'Lesson 1'])]);

    expect(checklistPageRows())->toBe(0);
});

it('answers 404 for a key this lesson does not carry', function (): void {
    $this->actingAs($this->trainee, 'trainee')
        ->post(checklistLesson(1).'/checklist/deadbeef', ['checked' => '1'])
        ->assertNotFound();

    expect(checklistPageRows())->toBe(0);
});

it('answers 404 for a course this learner does not hold', function (): void {
    $this->actingAs($this->trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(4)->toString().'/les/1/checklist/'.ChecklistItemKey::fromText('112 bellen')->toString(), ['checked' => '1'])
        ->assertNotFound();
});

it('refuses a stranger at the door, without a tick', function (): void {
    $this->post(checklistToggle(1, '112 bellen'), ['checked' => '1'])
        ->assertRedirect('/login');

    expect(checklistPageRows())->toBe(0);
});
