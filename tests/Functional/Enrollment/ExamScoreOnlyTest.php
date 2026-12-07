<?php

declare(strict_types=1);

use App\Models\TraineeUser;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;

/*
 * After an exam attempt the page is a score, and nothing else.
 *
 * The operator's decision (2026-12-04): the exam shows the score, the number of attempts,
 * pass or fail and when a retry opens - never a question. Before this, the page re-rendered
 * the whole exam as soon as the retry window opened, so the questions of a finished attempt
 * could be read at leisure and the next attempt became a lookup.
 *
 * The questions stay reachable for the attempt itself. A learner who may try again presses
 * "Opnieuw proberen" and the form is revealed by one GET, which the server refuses whenever
 * no retry is allowed.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');
});

/** The course summary the exam page shows above the score. */
function scoreContent(): void
{
    DB::connection('enrollment')->table('enrollment_course_content')->updateOrInsert(
        ['course_id' => uuid(2)->toString()],
        [
            'title' => json_encode(['nl' => 'EHBO voor de praktijk', 'en' => 'First aid in practice']),
            'summary' => json_encode(['nl' => 'Een korte cursus.', 'en' => 'A short course.']),
            'version' => 1,
            'source_event_id' => uuid(950)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}

/** The id of exam question $number. */
function scoreQuestionId(int $number): string
{
    return uuid(1000 + $number)->toString();
}

/** The id of option $option (0-based) of exam question $question. */
function scoreOptionId(int $question, int $option): string
{
    return uuid(2000 + $question * 10 + $option)->toString();
}

/** Two exam questions, pass mark 70, so a wrong pair is a fail. */
function scoreExamSet(): void
{
    $questions = [
        [
            'question_id' => scoreQuestionId(11),
            'position' => 1,
            'prompt' => ['nl' => 'Wat is de hulpverleningsketen?', 'en' => 'What is the chain of survival?'],
            'explanation' => ['nl' => 'De keten heeft vijf stappen.', 'en' => 'The chain has five steps.'],
            'correct_option_id' => scoreOptionId(11, 0),
            'options' => [
                ['option_id' => scoreOptionId(11, 0), 'position' => 1, 'label' => ['nl' => 'Vijf stappen', 'en' => 'Five steps']],
                ['option_id' => scoreOptionId(11, 1), 'position' => 2, 'label' => ['nl' => 'Drie stappen', 'en' => 'Three steps']],
                ['option_id' => scoreOptionId(11, 2), 'position' => 3, 'label' => ['nl' => 'Twee stappen', 'en' => 'Two steps']],
            ],
        ],
        [
            'question_id' => scoreQuestionId(12),
            'position' => 2,
            'prompt' => ['nl' => 'Wanneer start je reanimatie?', 'en' => 'When do you start resuscitation?'],
            'explanation' => ['nl' => 'Zonder normale ademhaling begin je.', 'en' => 'You start without normal breathing.'],
            'correct_option_id' => scoreOptionId(12, 1),
            'options' => [
                ['option_id' => scoreOptionId(12, 0), 'position' => 1, 'label' => ['nl' => 'Altijd', 'en' => 'Always']],
                ['option_id' => scoreOptionId(12, 1), 'position' => 2, 'label' => ['nl' => 'Bij bewusteloosheid zonder ademhaling', 'en' => 'When unconscious and not breathing']],
                ['option_id' => scoreOptionId(12, 2), 'position' => 3, 'label' => ['nl' => 'Nooit', 'en' => 'Never']],
            ],
        ],
    ];

    DB::connection('enrollment')->table('enrollment_question_sets')->updateOrInsert(
        ['owner_type' => 'course', 'owner_id' => uuid(2)->toString()],
        [
            'course_id' => uuid(2)->toString(),
            'pass_mark' => 70,
            'questions' => json_encode($questions),
            'version' => 1,
            'source_event_id' => uuid(971)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}

/** A learner who finished both lessons, so the exam is open to her. */
function scoreEnrol(Id $learnerId): Enrollment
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

    $enrollment->completeLesson(uuid(10), at('2026-01-02 09:00:00'));
    $enrollment->completeLesson(uuid(11), at('2026-01-02 09:30:00'), true);

    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();

    return $enrollment;
}

function scoreExamUrl(string $query = ''): string
{
    return '/mijn-cursussen/'.uuid(2)->toString().'/examen'.$query;
}

/**
 * Moves the attempt into the past, so the retry window is over without moving the clock.
 *
 * The controller and the queries it holds are resolved once per booted application, so a
 * second `frozenClock()` inside one test would leave the page reading the first one. The
 * row is the same fact either way: this attempt was made half an hour before the page
 * that reads it.
 */
function scoreAgeTheAttempt(string $recordedAt = '2026-01-01 08:30:00'): void
{
    DB::connection('enrollment')->table('enrollment_attempts')->update(['recorded_at' => $recordedAt]);
}

/** One failing attempt, over HTTP, the way the page submits it. */
function scoreFailTheExam(TestCase $case, TraineeUser $trainee): void
{
    $case->actingAs($trainee, 'trainee')
        ->post(scoreExamUrl(), [
            'answers' => [
                scoreQuestionId(11) => scoreOptionId(11, 1),
                scoreQuestionId(12) => scoreOptionId(12, 2),
            ],
        ])
        ->assertRedirect(scoreExamUrl());
}

it('shows the score of a failed attempt and none of the questions', function (): void {
    frozenClock('2026-01-01 09:00:00');

    $trainee = aTrainee();
    scoreEnrol(Id::fromString((string) $trainee->getKey()));
    scoreContent();
    scoreExamSet();

    scoreFailTheExam($this, $trainee);

    $response = $this->actingAs($trainee, 'trainee')->get(scoreExamUrl())->assertOk();

    // What the result of an attempt is made of: the score, how many attempts, whether it
    // was enough, and when the next one opens.
    $response
        ->assertSee(__('trainee.quiz.best').': 0%')
        ->assertSee(__('trainee.quiz.attempts').': 1')
        ->assertSee(__('trainee.quiz.failed'))
        ->assertSee(__('trainee.quiz.retry_at', ['time' => '2026-01-01 09:15']));

    // And not a word of the exam itself: a question that can be read after the attempt
    // turns the next attempt into a lookup.
    $response
        ->assertDontSee('Wat is de hulpverleningsketen?')
        ->assertDontSee('Wanneer start je reanimatie?')
        ->assertDontSee('Vijf stappen')
        ->assertDontSee('name="answers[', false);
});

it('keeps the questions off the page until the learner asks for them, and only when a retry is allowed', function (): void {
    frozenClock('2026-01-01 09:00:00');

    $trainee = aTrainee();
    scoreEnrol(Id::fromString((string) $trainee->getKey()));
    scoreContent();
    scoreExamSet();

    scoreFailTheExam($this, $trainee);

    // Inside the window nothing can be asked for: the reveal is not on the page, and the
    // server refuses the same request made by hand.
    $this->actingAs($trainee, 'trainee')
        ->get(scoreExamUrl())
        ->assertOk()
        ->assertSee(__('trainee.quiz.retry_at', ['time' => '2026-01-01 09:15']))
        ->assertDontSee(__('trainee.quiz.retake'))
        ->assertDontSee('Wat is de hulpverleningsketen?');

    $this->actingAs($trainee, 'trainee')
        ->get(scoreExamUrl('?retake=1'))
        ->assertOk()
        ->assertSee(__('trainee.quiz.retry_at', ['time' => '2026-01-01 09:15']))
        ->assertDontSee('Wat is de hulpverleningsketen?')
        ->assertDontSee('name="answers[', false);

    // The window has passed. The page still shows the result of the attempt and offers the
    // retake; the questions are behind one more GET.
    scoreAgeTheAttempt();

    $this->actingAs($trainee, 'trainee')
        ->get(scoreExamUrl())
        ->assertOk()
        ->assertSee(__('trainee.quiz.best').': 0%')
        ->assertSee(__('trainee.quiz.failed'))
        ->assertSee(__('trainee.quiz.retake'))
        ->assertSee('href="'.route('learner.exam.show', ['course' => uuid(2)->toString(), 'retake' => 1]).'"', false)
        ->assertDontSee('Wat is de hulpverleningsketen?')
        ->assertDontSee('name="answers[', false);

    $this->actingAs($trainee, 'trainee')
        ->get(scoreExamUrl('?retake=1'))
        ->assertOk()
        ->assertSee('Wat is de hulpverleningsketen?')
        ->assertSee('name="answers[', false)
        // Asking for the form is not a second rule: the result of the last attempt stays
        // on the page above the questions it is about.
        ->assertSee(__('trainee.quiz.best').': 0%');
});

it('shows the questions straight away to a learner who has not attempted the exam yet', function (): void {
    frozenClock('2026-01-01 09:00:00');

    $trainee = aTrainee();
    scoreEnrol(Id::fromString((string) $trainee->getKey()));
    scoreContent();
    scoreExamSet();

    $this->actingAs($trainee, 'trainee')
        ->get(scoreExamUrl())
        ->assertOk()
        ->assertSee('Wat is de hulpverleningsketen?')
        ->assertSee('name="answers[', false)
        ->assertDontSee(__('trainee.quiz.retake'))
        ->assertDontSee(__('trainee.quiz.failed'));
});

it('offers the exam to a learner who failed once, once the retry window has passed', function (): void {
    frozenClock('2026-01-01 09:00:00');

    $trainee = aTrainee();
    scoreEnrol(Id::fromString((string) $trainee->getKey()));
    scoreContent();
    scoreExamSet();

    scoreFailTheExam($this, $trainee);

    // A failed exam is not a lock-out: after the window the retake is accepted, and the
    // second attempt is a real one - a new row, and a new page without the questions.
    scoreAgeTheAttempt();

    $this->actingAs($trainee, 'trainee')
        ->post(scoreExamUrl(), [
            'answers' => [
                scoreQuestionId(11) => scoreOptionId(11, 0),
                scoreQuestionId(12) => scoreOptionId(12, 1),
            ],
        ])
        ->assertRedirect(scoreExamUrl());

    expect(DB::connection('enrollment')->table('enrollment_attempts')->count())->toBe(2);

    $this->actingAs($trainee, 'trainee')
        ->get(scoreExamUrl())
        ->assertOk()
        ->assertSee(__('trainee.quiz.passed'))
        ->assertDontSee('Wat is de hulpverleningsketen?');
});
