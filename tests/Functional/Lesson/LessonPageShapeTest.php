<?php

declare(strict_types=1);

use App\Models\TraineeUser;
use Illuminate\Support\Facades\DB;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;

/*
 * The shape of a course page and a lesson page (PR 19c §11): the lesson list folds into a
 * native details whose summary is the position, the quiz and the verdict on the attempt
 * just made are one anchored block, and the last lesson's way on is the final exam or the
 * course overview instead of a "next lesson" that has nowhere to go.
 *
 * These are the page's own properties: which lesson can be pressed is PR 19d's list, and
 * the copy of a locked row is §12's. What is pinned here is the fold, the anchor and the
 * exit, because those are what the operator asked for on the merged build.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    $this->trainee = aTrainee();
});

/**
 * A published course of $count lessons - ids 10, 11, 12, ... - with translated titles.
 *
 * @return list<Id>
 */
function shapeCourse(int $count): array
{
    $lessons = [];

    for ($index = 0; $index < $count; $index++) {
        $lessons[] = uuid(10 + $index);
    }

    seedCourseCurriculum(uuid(2), $lessons, [], 'published', 1, 'EHBO voor de praktijk');
    shapeContent($count);

    return $lessons;
}

/** The course summary and one title, body and goal per lesson, in the learner's language. */
function shapeContent(int $count): void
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

    for ($index = 0; $index < $count; $index++) {
        $position = $index + 1;

        DB::connection('enrollment')->table('enrollment_lesson_content')->updateOrInsert(
            ['course_id' => uuid(2)->toString(), 'lesson_id' => uuid(10 + $index)->toString()],
            [
                'minutes' => 20,
                'title' => json_encode(['nl' => 'Les '.$position, 'en' => 'Lesson '.$position]),
                'body' => json_encode(['nl' => 'Inhoud van les '.$position.'.', 'en' => 'Content of lesson '.$position.'.']),
                'objectives' => json_encode(['nl' => '- Doel '.$position, 'en' => '- Goal '.$position]),
                'done_when' => json_encode(['nl' => '- [ ] Klaar '.$position, 'en' => '- [ ] Done '.$position]),
                'source_event_id' => uuid(960 + $position)->toString(),
                'updated_at' => $now,
            ],
        );
    }
}

/**
 * One learner in the course this test just seeded.
 *
 * @param  TraineeUser  $trainee
 * @param  list<Id>  $lessons
 */
function shapeEnrol($trainee, array $lessons): Enrollment
{
    $enrollment = Enrollment::enroll(
        uuid(3),
        Id::fromString((string) $trainee->getKey()),
        learnerName('Anna de Vries'),
        uuid(2),
        $lessons,
        [],
        at('2026-01-01 09:00:00'),
    );

    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();

    return $enrollment;
}

/**
 * One exam question for the whole course: the last lesson's way on is the exam, and an
 * exam that does not exist is a different branch.
 */
function shapeExam(): void
{
    DB::connection('enrollment')->table('enrollment_question_sets')->updateOrInsert(
        ['owner_type' => 'course', 'owner_id' => uuid(2)->toString()],
        [
            'course_id' => uuid(2)->toString(),
            'pass_mark' => 70,
            'questions' => json_encode([[
                'question_id' => uuid(1001)->toString(),
                'position' => 1,
                'prompt' => ['nl' => 'Wat is de eerste stap?', 'en' => 'What is the first step?'],
                'explanation' => ['nl' => 'Eerst de plek veilig maken.', 'en' => 'Make the place safe first.'],
                'correct_option_id' => uuid(2001)->toString(),
                'options' => [
                    ['option_id' => uuid(2001)->toString(), 'position' => 1, 'label' => ['nl' => 'Veiligheid', 'en' => 'Safety']],
                    ['option_id' => uuid(2002)->toString(), 'position' => 2, 'label' => ['nl' => 'Reanimatie', 'en' => 'Resuscitation']],
                ],
            ]]),
            'version' => 1,
            'source_event_id' => uuid(971)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}

/** One quiz question on a lesson, so an attempt can be made and a verdict rendered. */
function shapeLessonQuiz(int $lesson): void
{
    DB::connection('enrollment')->table('enrollment_question_sets')->updateOrInsert(
        ['owner_type' => 'lesson', 'owner_id' => uuid($lesson)->toString()],
        [
            'course_id' => uuid(2)->toString(),
            'pass_mark' => null,
            'questions' => json_encode([[
                'question_id' => uuid(1005)->toString(),
                'position' => 1,
                'prompt' => ['nl' => 'Wat is de eerste stap?', 'en' => 'What is the first step?'],
                'explanation' => ['nl' => 'Eerst de plek veilig maken.', 'en' => 'Make the place safe first.'],
                'correct_option_id' => uuid(2001)->toString(),
                'options' => [
                    ['option_id' => uuid(2001)->toString(), 'position' => 1, 'label' => ['nl' => 'Veiligheid', 'en' => 'Safety']],
                    ['option_id' => uuid(2002)->toString(), 'position' => 2, 'label' => ['nl' => 'Reanimatie', 'en' => 'Resuscitation']],
                ],
            ]]),
            'version' => 1,
            'source_event_id' => uuid(972)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}

function shapeCourseUrl(): string
{
    return '/mijn-cursussen/'.uuid(2)->toString();
}

function shapeLessonUrl(int $position): string
{
    return shapeCourseUrl().'/les/'.$position;
}

/** The summary line of the fold, as the browser reads it. */
function shapeSummary(string $html): string
{
    $document = shapeDom($html);
    $nodes = (new DOMXPath($document))->query('//details[contains(@class, "lesson-fold")]/summary');
    $summary = $nodes === false ? null : $nodes->item(0);

    return $summary instanceof DOMElement
        ? trim((string) preg_replace('/\s+/', ' ', $summary->textContent))
        : '';
}

/** How many nodes a query finds; the analyzer is spared having to trust `length`. */
function shapeCount(DOMDocument $document, string $query): int
{
    $nodes = (new DOMXPath($document))->query($query);

    return $nodes === false ? 0 : $nodes->length;
}

/** Whether the list of lessons shows itself without being pressed. */
function shapeFolded(string $html): bool
{
    $nodes = (new DOMXPath(shapeDom($html)))->query('//details[contains(@class, "lesson-fold")]');
    $details = $nodes === false ? null : $nodes->item(0);

    if (! $details instanceof DOMElement) {
        throw new RuntimeException('the page carries no foldable lesson list');
    }

    return $details->hasAttribute('open');
}

function shapeDom(string $html): DOMDocument
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return $document;
}

it('keeps a long course folded, and the summary says where the learner stands', function (): void {
    shapeEnrol($this->trainee, shapeCourse(20));

    $html = $this->actingAs($this->trainee, 'trainee')->get(shapeCourseUrl())->assertOk()->getContent() ?: '';

    // Closed, because twenty rows would push the lesson itself off the page.
    expect(shapeFolded($html))->toBeFalse()
        ->and(shapeSummary($html))->toBe(__('trainee.courses.lessons_done_now', ['done' => 0, 'total' => 20, 'title' => 'Les 1']));

    // Every row is still in the markup: a closed list is hidden, never dropped.
    expect(substr_count($html, '<li>'))->toBeGreaterThanOrEqual(20);
});

it('opens itself when the whole course fits, and stays closed from six lessons on', function (): void {
    shapeEnrol($this->trainee, shapeCourse(5));

    $five = $this->actingAs($this->trainee, 'trainee')->get(shapeCourseUrl())->assertOk()->getContent() ?: '';
    expect(shapeFolded($five))->toBeTrue();

    emptyEnrollmentSchema();
    shapeEnrol($this->trainee, shapeCourse(6));

    $six = $this->actingAs($this->trainee, 'trainee')->get(shapeCourseUrl())->assertOk()->getContent() ?: '';
    expect(shapeFolded($six))->toBeFalse();
});

it('says which lesson of how many this page is, and marks that row as the current one', function (): void {
    shapeEnrol($this->trainee, shapeCourse(20));

    $html = $this->actingAs($this->trainee, 'trainee')->get(shapeLessonUrl(1))->assertOk()->getContent() ?: '';

    expect(shapeSummary($html))->toBe(__('trainee.courses.lessons_here', ['position' => 1, 'total' => 20, 'title' => 'Les 1']))
        // Where the page sits in the course is said inside the list too, for a screen
        // reader that jumps straight to the open row.
        ->and($html)->toContain('aria-current="page"');
});

it('drops the "now" once every lesson is done, and never reaches for stored state', function (): void {
    $lessons = shapeCourse(6);
    shapeEnrol($this->trainee, $lessons);

    foreach ($lessons as $index => $lessonId) {
        $this->actingAs($this->trainee, 'trainee')
            ->post(shapeCourseUrl().'/lessen/'.$lessonId->toString())
            ->assertRedirect(shapeLessonUrl($index + 1));
    }

    $html = $this->actingAs($this->trainee, 'trainee')->get(shapeCourseUrl())->assertOk()->getContent() ?: '';

    expect(shapeSummary($html))->toBe(__('trainee.courses.lessons_done', ['done' => 6, 'total' => 6]))
        // Native disclosure: the browser keeps the open state, so nothing is stored and no
        // script decides whether the list is on screen.
        ->and($html)->not->toContain('localStorage')
        ->and($html)->not->toContain('data-fold');
});

it('renders the verdict of an attempt inside the quiz block the anchor names', function (): void {
    $lessons = shapeCourse(2);
    shapeEnrol($this->trainee, $lessons);
    shapeLessonQuiz(10);

    $this->actingAs($this->trainee, 'trainee')
        ->post(shapeCourseUrl().'/lessen/'.uuid(10)->toString().'/quiz', [
            'answers' => [uuid(1005)->toString() => uuid(2001)->toString()],
        ])
        ->assertRedirect(shapeLessonUrl(1).'#quiz');

    $document = shapeDom($this->actingAs($this->trainee, 'trainee')->get(shapeLessonUrl(1))->assertOk()->getContent() ?: '');

    // One block, one id: the sentence and the questions that earned it are anchored
    // together, so checking answers can land on both instead of at the top of the page.
    // The attempt finished the lesson, so the block keeps the verdict and loses the form:
    // a finished lesson is read, never answered a second time.
    expect(shapeCount($document, '//*[@id="quiz"][contains(@class, "quiz-block")]'))->toBe(1)
        ->and(shapeCount($document, '//*[@id="quiz"]//ol[contains(@class, "feedback")]/li'))->toBe(1)
        ->and(shapeCount($document, '//*[@id="quiz"]//form[@data-quiz]'))->toBe(0);

    // The block is what the anchor parks under the header, not under it.
    expect(file_get_contents(resource_path('views/components/shell/styles.blade.php')))
        ->toContain('.vp .quiz-block { scroll-margin-top');
});

it('hands the last lesson of a course with a final exam to the exam', function (): void {
    $lessons = shapeCourse(2);
    shapeEnrol($this->trainee, $lessons);
    shapeExam();

    $this->actingAs($this->trainee, 'trainee')->post(shapeCourseUrl().'/lessen/'.uuid(10)->toString());
    $this->actingAs($this->trainee, 'trainee')->post(shapeCourseUrl().'/lessen/'.uuid(11)->toString());

    $this->actingAs($this->trainee, 'trainee')
        ->get(shapeLessonUrl(2))
        ->assertOk()
        ->assertSee(__('trainee.quiz.to_exam'))
        ->assertSee('href="'.route('learner.exam.show', ['course' => uuid(2)->toString()]).'"', false)
        // "Next lesson" has nowhere to go on the last lesson, so it is not there at all.
        ->assertDontSee(__('trainee.courses.next_lesson'))
        // One primary action per screen: the way on, and not the quiz button as well.
        ->assertSee('button--primary', false);
});

it('hands the last lesson of a course without an exam back to the course', function (): void {
    $lessons = shapeCourse(2);
    shapeEnrol($this->trainee, $lessons);

    $this->actingAs($this->trainee, 'trainee')->post(shapeCourseUrl().'/lessen/'.uuid(10)->toString());
    $this->actingAs($this->trainee, 'trainee')->post(shapeCourseUrl().'/lessen/'.uuid(11)->toString());

    $this->actingAs($this->trainee, 'trainee')
        ->get(shapeLessonUrl(2))
        ->assertOk()
        ->assertSee(__('trainee.courses.back_to_course'))
        ->assertSee('href="'.route('learner.courses.show', ['course' => uuid(2)->toString()]).'"', false)
        ->assertDontSee(__('trainee.quiz.to_exam'))
        ->assertDontSee(__('trainee.courses.next_lesson'));
});

it('keeps "next lesson" on every lesson that has one', function (): void {
    $lessons = shapeCourse(3);
    shapeEnrol($this->trainee, $lessons);
    shapeExam();

    $this->actingAs($this->trainee, 'trainee')->post(shapeCourseUrl().'/lessen/'.uuid(10)->toString());

    $this->actingAs($this->trainee, 'trainee')
        ->get(shapeLessonUrl(1))
        ->assertOk()
        ->assertSee(__('trainee.courses.next_lesson'))
        ->assertSee('rel="next" href="'.route('learner.lessons.show', ['course' => uuid(2)->toString(), 'lesson' => 2]).'"', false)
        ->assertDontSee(__('trainee.quiz.to_exam'));
});
