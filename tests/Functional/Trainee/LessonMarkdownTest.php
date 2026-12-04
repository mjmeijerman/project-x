<?php

declare(strict_types=1);

use App\Models\TraineeUser;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;

/*
 * What a lesson body and its checklists look like once they reach the screen.
 *
 * Two complaints from the operator's own screen live here: the green `\2713` that the
 * stylesheet printed instead of a marker (a doubled backslash is not a CSS escape), and
 * the literal `[ ]` that a task item left in the text because nothing turned it into a
 * box. The page is read as a trainee reads it - the rendered html, not a stylesheet grep -
 * so the assertions are about what a browser would show.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');

    // One trainee for the whole test: a second one is a second enrollment and the page
    // would show two courses.
    $this->trainee = aTrainee();
    markdownLesson($this->trainee);
});

/**
 * One enrolled trainee, and two lessons whose text carries everything this file is about.
 */
function markdownLesson(TraineeUser $trainee): void
{
    DB::connection('enrollment')->table('enrollment_course_content')->updateOrInsert(
        ['course_id' => uuid(2)->toString()],
        [
            'title' => json_encode(['nl' => 'EHBO voor de praktijk', 'en' => 'First aid in practice']),
            'summary' => json_encode(['nl' => 'Een korte cursus.', 'en' => 'A short course.']),
            'version' => 1,
            'source_event_id' => uuid(951)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );

    $body = <<<'MD'
    ## Opdrachten

    - [ ] `php -v` print 8.2 of hoger
    - [x] `composer --version` print 2.x

    ```bash
    php -v
    ```

    | commando | doet |
    | --- | --- |
    | `php -v` | versie |

    [documentatie](https://example.com/docs)

    <script>alert('xss')</script>
    <style>body { color: red }</style>
    MD;

    foreach ([10 => 1, 11 => 2] as $lesson => $position) {
        DB::connection('enrollment')->table('enrollment_lesson_content')->updateOrInsert(
            ['course_id' => uuid(2)->toString(), 'lesson_id' => uuid($lesson)->toString()],
            [
                'minutes' => 20,
                'title' => json_encode(['nl' => 'Les '.$position, 'en' => 'Lesson '.$position]),
                // The first lesson carries the markdown; the second one is the one that
                // gets completed, so "afgerond" and "nog niet" can be told apart.
                'body' => json_encode(['nl' => $position === 1 ? $body : 'Korte les.', 'en' => 'Short lesson.']),
                'objectives' => json_encode(['nl' => '- Doel '.$position, 'en' => '- Goal '.$position]),
                'done_when' => json_encode(['nl' => "- [ ] Klaar één\n- [x] Klaar twee", 'en' => '- [ ] Done one']),
                'source_event_id' => uuid(961 + $position)->toString(),
                'updated_at' => '2026-01-01 09:00:00',
            ],
        );
    }

    $enrollment = Enrollment::enroll(
        uuid(3),
        Id::fromString((string) $trainee->getKey()),
        learnerName('Anna de Vries'),
        uuid(2),
        [uuid(10), uuid(11)],
        [],
        at('2026-01-01 09:00:00'),
    );

    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();
}

/**
 * Lesson 1's own page: the body that carries everything this file is about, read where a
 * trainee reads it - one lesson per page since PR 19d.
 */
function markdownPage(TestCase $test, TraineeUser $trainee): string
{
    return $test->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString().'/les/1')
        ->assertOk()
        ->getContent() ?: '';
}

/**
 * The lesson as a browser builds it, so an assertion is about the document and not about
 * a substring that a comment could also contain.
 */
function markdownBody(string $html): DOMXPath
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new DOMXPath($document);
}

/**
 * @return list<DOMElement>
 */
function markdownElements(DOMXPath $xpath, string $query): array
{
    $nodes = $xpath->query($query);
    $elements = [];

    if ($nodes !== false) {
        foreach ($nodes as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node;
            }
        }
    }

    return $elements;
}

it('prints a task item as a real checkbox in the checklist, with the state the author wrote', function (): void {
    $html = markdownPage($this, $this->trainee);
    $xpath = markdownBody($html);

    // A task item is a thing a trainee answers, so it leaves the body for the checklist:
    // one box, one label, one form. The body keeps every other line and drops the boxes
    // it used to print in place.
    expect(markdownElements($xpath, '//div[contains(@class, "lesson-body")]//input'))->toBeEmpty();

    $boxes = markdownElements($xpath, '//fieldset[contains(@class, "checklist")]//input[@type="checkbox"]');

    expect($boxes)->toHaveCount(2);

    [$empty, $ticked] = $boxes;

    // `- [ ] ` is an empty box, `- [x] ` is a ticked one, and neither is disabled: they
    // are the trainee's to change, and the author's mark is only where they start.
    expect($empty->hasAttribute('checked'))->toBeFalse()
        ->and($ticked->hasAttribute('checked'))->toBeTrue()
        ->and($empty->hasAttribute('disabled'))->toBeFalse()
        ->and($ticked->hasAttribute('disabled'))->toBeFalse();

    // Each box has a label pointing at it, and that label is the sentence the author wrote.
    foreach ($boxes as $box) {
        expect(markdownElements($xpath, '//label[@for="'.$box->getAttribute('id').'"]'))->toHaveCount(1);
    }

    // The literal notation the box replaced is gone from the page.
    expect($html)->not->toContain('[ ]')
        ->and($html)->not->toContain('[x]');
});

it('keeps the rest of the body: heading, code block, table, and a link out', function (): void {
    $xpath = markdownBody(markdownPage($this, $this->trainee));
    $body = '//div[contains(@class, "lesson-body")]';

    expect(markdownElements($xpath, $body.'//h2'))->toHaveCount(1)
        ->and(markdownElements($xpath, $body.'//pre/code[contains(@class, "language-bash")]'))->toHaveCount(1)
        ->and(markdownElements($xpath, $body.'//table/thead'))->toHaveCount(1)
        ->and(markdownElements($xpath, $body.'//table/tbody/tr'))->toHaveCount(1);

    $links = markdownElements($xpath, $body.'//a[contains(@href, "example.com")]');

    expect($links)->toHaveCount(1);

    // A link that leaves the site cannot reach back through window.opener.
    expect($links[0]->getAttribute('rel'))->toContain('noopener')
        ->and($links[0]->getAttribute('target'))->toBe('_blank');
});

it('strips a script and a style an author typed into a body', function (): void {
    $html = markdownPage($this, $this->trainee);
    $xpath = markdownBody($html);
    $body = '//div[contains(@class, "lesson-body")]';

    expect(markdownElements($xpath, $body.'//script'))->toBeEmpty()
        ->and(markdownElements($xpath, $body.'//style'))->toBeEmpty()
        ->and(markdownElements($xpath, $body.'//*[contains(text(), "alert(")]'))->toBeEmpty();
});

it('shows no literal backslash-2713 anywhere on the lesson page', function (): void {
    $html = markdownPage($this, $this->trainee);

    // The stylesheet used to say content: '\\2713', which is a backslash and four digits,
    // and the browser printed exactly that in success green before every condition.
    expect($html)->not->toContain('\\2713')
        ->and($html)->toContain("content: '☐'");
});

it('marks the checklist once at the top when the lesson is done, and never per item', function (): void {
    // Lesson one first: the course is walked in order, and a later lesson is refused
    // until the one before it is done.
    $this->actingAs($this->trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(10)->toString())
        ->assertRedirect();

    $this->actingAs($this->trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(11)->toString())
        ->assertRedirect();

    $html = markdownPage($this, $this->trainee);
    $xpath = markdownBody($html);

    expect(markdownElements($xpath, '//ul[contains(@class, "checks")]/li'))->toHaveCount(2)
        // One lesson on the page, so its own two conditions - and "Klaar als" is a list of
        // conditions, so no item claims to be achieved.
        ->and(markdownElements($xpath, '//ul[contains(@class, "checks")]/li[contains(text(), "✓")]'))->toBeEmpty()
        ->and($html)->toContain(__('trainee.courses.lesson_completed'));
});
