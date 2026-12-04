<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;

/*
 * One lesson per page, and the door only open where somebody has been (PR 19d).
 *
 * The list of lessons is a projection of the course's own order rule, so these tests ask
 * the page the two questions a trainee asks: which lesson can I press, and what does the
 * page say when I type a url for one that is not open yet. A locked lesson is text with a
 * lock, never a link that answers 403 and never a greyed-out button.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    // Three lessons, because "the one after the one I just finished" and "the one after
    // that is still closed" need a third row to be told apart.
    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11), uuid(12)], [], 'published', 1, 'EHBO voor de praktijk');
    navigationContent();

    $this->trainee = aTrainee();
    navigationEnrolment(Id::fromString((string) $this->trainee->getKey()));
});

/** The course page and a lesson page, so a test never spells out a url twice. */
function navigationCourse(): string
{
    return '/mijn-cursussen/'.uuid(2)->toString();
}

function navigationLesson(int $position): string
{
    return navigationCourse().'/les/'.$position;
}

/** The absolute url a rendered href carries, which is what a page links to. */
function navigationUrl(int $position): string
{
    return route('learner.lessons.show', ['course' => uuid(2)->toString(), 'lesson' => $position]);
}

function navigationComplete(int $lesson): string
{
    return navigationCourse().'/lessen/'.uuid($lesson)->toString();
}

/** One enrolled trainee in the three-lesson course. */
function navigationEnrolment(Id $learnerId): Enrollment
{
    $enrollment = Enrollment::enroll(
        uuid(3),
        $learnerId,
        learnerName('Anna de Vries'),
        uuid(2),
        [uuid(10), uuid(11), uuid(12)],
        [],
        at('2026-01-01 09:00:00'),
    );

    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();

    return $enrollment;
}

/** The text of the three lessons, translated, so a body is read where a trainee reads it. */
function navigationContent(): void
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

    foreach ([10 => 1, 11 => 2, 12 => 3] as $lesson => $position) {
        DB::connection('enrollment')->table('enrollment_lesson_content')->updateOrInsert(
            ['course_id' => uuid(2)->toString(), 'lesson_id' => uuid($lesson)->toString()],
            [
                'minutes' => 20,
                'title' => json_encode(['nl' => 'Les '.$position, 'en' => 'Lesson '.$position]),
                'body' => json_encode(['nl' => 'Inhoud van les '.$position.'.', 'en' => 'Content of lesson '.$position.'.']),
                'objectives' => json_encode(['nl' => '- Doel '.$position, 'en' => '- Goal '.$position]),
                'done_when' => json_encode(['nl' => "- [ ] Klaar $position", 'en' => '- [ ] Done']),
                'source_event_id' => uuid(960 + $position)->toString(),
                'updated_at' => $now,
            ],
        );
    }
}

/**
 * One question with two options, in the shape Catalog's fact event carries it.
 *
 * @return list<array<string, mixed>>
 */
function navigationQuestions(): array
{
    return [[
        'question_id' => uuid(1001)->toString(),
        'position' => 1,
        'prompt' => ['nl' => 'Wat is de eerste stap?', 'en' => 'What is the first step?'],
        'explanation' => ['nl' => 'Eerst kijk je of de plek veilig is.', 'en' => 'First check the scene.'],
        'correct_option_id' => uuid(2001)->toString(),
        'options' => [
            ['option_id' => uuid(2001)->toString(), 'position' => 1, 'label' => ['nl' => 'Veiligheid', 'en' => 'Safety']],
            ['option_id' => uuid(2002)->toString(), 'position' => 2, 'label' => ['nl' => 'Reanimatie', 'en' => 'Resuscitation']],
        ],
    ]];
}

function navigationQuestionSet(string $ownerType, string $ownerId, ?int $passMark): void
{
    DB::connection('enrollment')->table('enrollment_question_sets')->updateOrInsert(
        ['owner_type' => $ownerType, 'owner_id' => $ownerId],
        [
            'course_id' => uuid(2)->toString(),
            'pass_mark' => $passMark,
            'questions' => json_encode(navigationQuestions()),
            'version' => 1,
            'source_event_id' => uuid(970)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}

/**
 * The lesson index as the browser builds it: one row per lesson, and how many anchors each
 * row carries. A locked lesson has no anchor at all, which is the property that matters -
 * a class name would still leave a link to press.
 *
 * @return list<array{text: string, links: int, current: bool}>
 */
function navigationRows(string $html): array
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $xpath = new DOMXPath($document);
    $rows = [];

    foreach ($xpath->query('//nav[contains(@class, "lesson-index")]//li') ?: [] as $node) {
        if (! $node instanceof DOMElement) {
            continue;
        }

        $rows[] = [
            'text' => trim((string) preg_replace('/\s+/', ' ', $node->textContent)),
            'links' => $node->getElementsByTagName('a')->length,
            'current' => str_contains($document->saveHTML($node) ?: '', 'aria-current="page"'),
        ];
    }

    return $rows;
}

it('opens the first lesson of a fresh course, with no door on yet', function (): void {
    $this->actingAs($this->trainee, 'trainee')
        ->get(navigationLesson(1))
        ->assertOk()
        ->assertSee('Inhoud van les 1.')
        // Nothing before it, and nothing after it until this one is done.
        ->assertDontSee('rel="prev"', false)
        ->assertDontSee('rel="next"', false);
});

it('refuses a lesson that is not open yet, and points at the one that is', function (): void {
    $refused = $this->actingAs($this->trainee, 'trainee')
        ->get(navigationLesson(2))
        ->assertForbidden()
        ->assertSee(__('errors.lesson_out_of_order', ['lesson' => 'Les 1']))
        ->assertSee(__('trainee.courses.lesson_locked_title'));

    // The way on is the lesson that is actually open, not the course top.
    $refused->assertSee('href="'.navigationUrl(1).'"', false);
});

it('shows the locked lessons as text with a lock, and only the open one as a link', function (): void {
    $rows = navigationRows($this->actingAs($this->trainee, 'trainee')->get(navigationLesson(1))->assertOk()->getContent() ?: '');

    expect($rows)->toHaveCount(3)
        ->and(array_column($rows, 'links'))->toBe([1, 0, 0])
        ->and($rows[0]['current'])->toBeTrue()
        ->and($rows[1]['text'])->toContain('Les 2')
        // The sentence names the lesson it waits for, not just a number.
        ->and($rows[1]['text'])->toContain(__('trainee.quiz.locked_lesson', ['lesson' => '1. Les 1']))
        // Lesson three waits for lesson one as well: the order rule names the lesson that
        // blocks the road, not the one just before this row.
        ->and($rows[2]['text'])->toContain(__('trainee.quiz.locked_lesson', ['lesson' => '1. Les 1']));
});

it('opens the next lesson as soon as the one before it is done, in the same answer', function (): void {
    $this->actingAs($this->trainee, 'trainee')
        ->post(navigationComplete(10))
        ->assertRedirect(navigationLesson(1));

    // The page the redirect lands on already knows: the completion is recorded when the
    // answer renders, so the way on needs no second press.
    $this->actingAs($this->trainee, 'trainee')
        ->get(navigationLesson(1))
        ->assertOk()
        ->assertSee(__('trainee.courses.lesson_completed'))
        ->assertSee(__('trainee.courses.next_lesson'));

    $this->actingAs($this->trainee, 'trainee')
        ->get(navigationLesson(2))
        ->assertOk()
        ->assertSee('Inhoud van les 2.')
        ->assertSee('aria-current="page"', false)
        ->assertSee(__('trainee.courses.now'));
});

it('offers the previous lesson always, and the next one only once this lesson is done', function (): void {
    $this->actingAs($this->trainee, 'trainee')->post(navigationComplete(10));

    // Lesson two is open but not finished: back yes, on no.
    $this->actingAs($this->trainee, 'trainee')
        ->get(navigationLesson(2))
        ->assertOk()
        ->assertSee('rel="prev"', false)
        ->assertDontSee('rel="next"', false);

    $this->actingAs($this->trainee, 'trainee')->post(navigationComplete(11));

    $this->actingAs($this->trainee, 'trainee')
        ->get(navigationLesson(2))
        ->assertOk()
        ->assertSee('rel="next"', false)
        ->assertSee('rel="next" href="'.navigationUrl(3).'"', false);
});

it('answers 404 for a position the course does not have', function (): void {
    $this->actingAs($this->trainee, 'trainee')->get(navigationLesson(4))->assertNotFound();
    $this->actingAs($this->trainee, 'trainee')->get(navigationLesson(0))->assertNotFound();
});

it('answers 404 for a lesson of a course somebody else is enrolled in', function (): void {
    $bob = aTrainee('bob@example.com');

    $this->actingAs($bob, 'trainee')->get(navigationLesson(1))->assertNotFound();
});

it('brings a deep link back to the lesson after signing in', function (): void {
    $this->get(navigationLesson(2))->assertRedirect('/login');

    // The lesson is kept as the intended page and the factor is what opens the door:
    // the challenge redirects back to the lesson, not to the list.
    $this->post('/login', ['email' => 'anna@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertRedirect(route('two_factor.enrol.choose'))
        ->assertSessionHas('url.intended', url(navigationLesson(2)));
});

it('keeps the exam as the last door, closed until every lesson is done', function (): void {
    navigationQuestionSet('course', uuid(2)->toString(), 70);

    $closed = navigationRows($this->actingAs($this->trainee, 'trainee')->get(navigationLesson(1))->assertOk()->getContent() ?: '');

    // The exam is the last row of the list, and until the course is done it is text.
    expect($closed)->toHaveCount(4)
        ->and($closed[3]['links'])->toBe(0)
        ->and($closed[3]['text'])->toContain(__('trainee.quiz.exam_title'))
        ->and($closed[3]['text'])->toContain(__('trainee.quiz.exam_locked'));

    foreach ([10, 11, 12] as $lesson) {
        $this->actingAs($this->trainee, 'trainee')->post(navigationComplete($lesson));
    }

    $open = navigationRows($this->actingAs($this->trainee, 'trainee')->get(navigationCourse())->assertOk()->getContent() ?: '');

    expect($open[3]['links'])->toBe(1)
        ->and($open[3]['text'])->toContain(__('trainee.quiz.exam_title'));

    $this->actingAs($this->trainee, 'trainee')
        ->get(navigationCourse())
        ->assertSee('href="'.route('learner.exam.show', ['course' => uuid(2)->toString()]).'"', false);
});

it('shows the score a finished lesson earned', function (): void {
    navigationQuestionSet('lesson', uuid(10)->toString(), null);

    // Answered while the lesson was still open; the attempt itself finishes the lesson.
    $this->actingAs($this->trainee, 'trainee')
        ->post(navigationComplete(10).'/quiz', [
            'answers' => [uuid(1001)->toString() => uuid(2001)->toString()],
        ])
        ->assertRedirect(navigationLesson(1));

    expect(DB::connection('enrollment')->table('enrollment_attempts')->value('score_basis_points'))->toBe(10000);

    $this->actingAs($this->trainee, 'trainee')
        ->get(navigationCourse())
        ->assertOk()
        ->assertSee(__('trainee.quiz.score_percent', ['percent' => 100]));

    $rows = navigationRows($this->actingAs($this->trainee, 'trainee')->get(navigationCourse())->getContent() ?: '');

    expect($rows[0]['links'])->toBe(1)
        ->and($rows[0]['text'])->toContain(__('trainee.courses.done'));
});
