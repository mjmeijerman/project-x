<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;

/*
 * A finished lesson is read, never answered again.
 *
 * The operator's decision (2026-12-04): a lesson that is already completed keeps its
 * review - the question, the answer the learner gave, the correct answer and the
 * explanation - and loses the form. Before this, a completed lesson still rendered the
 * quiz in its secondary form, so the same questions could be answered over and over and
 * the review could be overwritten by a second attempt.
 *
 * The review is read from the recorded attempt, so a reload shows the same thing: the
 * GET below is that reload.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');
});

/** The translated title and body of both lessons, in the reader's language. */
function reviewContent(): void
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
        DB::connection('enrollment')->table('enrollment_lesson_content')->updateOrInsert(
            ['course_id' => uuid(2)->toString(), 'lesson_id' => uuid($lesson)->toString()],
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

/** The id of question $number of the lesson quiz. */
function reviewQuestionId(int $number): string
{
    return uuid(1000 + $number)->toString();
}

/** The id of option $option (0-based) of question $question. */
function reviewOptionId(int $question, int $option): string
{
    return uuid(2000 + $question * 10 + $option)->toString();
}

/** Two questions on lesson one, with the key and an explanation behind each. */
function reviewQuiz(): void
{
    $questions = [
        [
            'question_id' => reviewQuestionId(1),
            'position' => 1,
            'prompt' => ['nl' => 'Wat is de eerste stap?', 'en' => 'What is the first step?'],
            'explanation' => ['nl' => 'Eerst kijk je of de plek veilig is.', 'en' => 'First check that the place is safe.'],
            'correct_option_id' => reviewOptionId(1, 0),
            'options' => [
                ['option_id' => reviewOptionId(1, 0), 'position' => 1, 'label' => ['nl' => 'Veiligheid', 'en' => 'Safety']],
                ['option_id' => reviewOptionId(1, 1), 'position' => 2, 'label' => ['nl' => 'Reanimatie', 'en' => 'Resuscitation']],
                ['option_id' => reviewOptionId(1, 2), 'position' => 3, 'label' => ['nl' => 'Bellen', 'en' => 'Calling']],
            ],
        ],
        [
            'question_id' => reviewQuestionId(2),
            'position' => 2,
            'prompt' => ['nl' => 'Hoe vaak per minuut?', 'en' => 'How often per minute?'],
            'explanation' => ['nl' => 'Honderd tot honderdtwintig compressies.', 'en' => 'One hundred to one hundred and twenty compressions.'],
            'correct_option_id' => reviewOptionId(2, 1),
            'options' => [
                ['option_id' => reviewOptionId(2, 0), 'position' => 1, 'label' => ['nl' => '60', 'en' => '60']],
                ['option_id' => reviewOptionId(2, 1), 'position' => 2, 'label' => ['nl' => '100', 'en' => '100']],
                ['option_id' => reviewOptionId(2, 2), 'position' => 3, 'label' => ['nl' => '140', 'en' => '140']],
            ],
        ],
    ];

    DB::connection('enrollment')->table('enrollment_question_sets')->updateOrInsert(
        ['owner_type' => 'lesson', 'owner_id' => uuid(10)->toString()],
        [
            'course_id' => uuid(2)->toString(),
            'pass_mark' => null,
            'questions' => json_encode($questions),
            'version' => 1,
            'source_event_id' => uuid(970)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}

function reviewEnrol(Id $learnerId): Enrollment
{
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

    return $enrollment;
}

function reviewLessonUrl(string $path = ''): string
{
    return '/mijn-cursussen/'.uuid(2)->toString().$path;
}

/** A parsed page, so "no form element" is asked of the document and not of a substring. */
function reviewDom(string $html): DOMDocument
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return $document;
}

/** How many nodes a query finds; the analyzer is spared having to trust `length`. */
function reviewCount(DOMDocument $document, string $query): int
{
    $nodes = (new DOMXPath($document))->query($query);

    return $nodes === false ? 0 : $nodes->length;
}

it('shows the review of a finished lesson, and nothing that could answer it again', function (): void {
    $trainee = aTrainee();
    reviewEnrol(Id::fromString((string) $trainee->getKey()));
    reviewContent();
    reviewQuiz();

    // One wrong and one right answer, so the review owes all four parts: the question, the
    // answer she gave, the correct answer and the explanation.
    $this->actingAs($trainee, 'trainee')
        ->post(reviewLessonUrl('/lessen/'.uuid(10)->toString().'/quiz'), [
            'answers' => [
                reviewQuestionId(1) => reviewOptionId(1, 1),
                reviewQuestionId(2) => reviewOptionId(2, 1),
            ],
        ])
        ->assertRedirect(reviewLessonUrl('/les/1').'#quiz');

    $html = $this->actingAs($trainee, 'trainee')->get(reviewLessonUrl('/les/1'))->assertOk()->getContent() ?: '';
    $document = reviewDom($html);

    // The review, read from the recorded attempt: the same page after a reload.
    expect($html)->toContain('Wat is de eerste stap?')
        ->toContain(__('trainee.quiz.your_answer').': Reanimatie')
        ->toContain(__('trainee.quiz.right_answer').': Veiligheid')
        ->toContain('Eerst kijk je of de plek veilig is.')
        ->toContain(__('trainee.quiz.correct'));

    // And no form: not a radio, not a submit, no quiz block at all. The lesson is done;
    // a second attempt would only overwrite the review of the first.
    expect(reviewCount($document, '//*[@id="quiz"]//input[@type="radio"]'))->toBe(0)
        ->and(reviewCount($document, '//*[@id="quiz"]//button[@type="submit"]'))->toBe(0)
        ->and(reviewCount($document, '//*[@id="quiz"]//form'))->toBe(0)
        ->and(reviewCount($document, '//form[@data-quiz]'))->toBe(0)
        ->and(reviewCount($document, '//input[@type="radio"]'))->toBe(0);
});

it('still offers the quiz of a lesson that is not finished', function (): void {
    $trainee = aTrainee();
    reviewEnrol(Id::fromString((string) $trainee->getKey()));
    reviewContent();
    reviewQuiz();

    $document = reviewDom($this->actingAs($trainee, 'trainee')->get(reviewLessonUrl('/les/1'))->assertOk()->getContent() ?: '');

    // The other half of the rule: an open lesson is the page that asks. Removing the form
    // from a finished lesson must not remove it from the lesson that has to be answered.
    expect(reviewCount($document, '//*[@id="quiz"]//form[@data-quiz]'))->toBe(1)
        ->and(reviewCount($document, '//*[@id="quiz"]//input[@type="radio"]'))->toBe(6)
        ->and(reviewCount($document, '//*[@id="quiz"]//button[@type="submit"]'))->toBe(1);
});
