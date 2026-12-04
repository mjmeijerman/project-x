<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;

/*
 * The quiz and the final exam, over HTTP: what the page shows, what one submission does,
 * and what it refuses.
 *
 * The content and the question sets are seeded straight into Enrollment's projection here
 * - that is how they arrive in production too, from Catalog's outbox - so these tests are
 * about the shell and the aggregate, not about the seeder.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');
    seedContentProjection();
    seedLessonQuiz(uuid(10));
    seedExam(uuid(2));
});

/**
 * The titles, the bodies and one sentence of summary, in both locales.
 */
function seedContentProjection(): void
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

/** The question id a test names; ids are UUIDs here because the domain only knows UUIDs. */
function quizId(int $number): string
{
    return uuid(1000 + $number)->toString();
}

/** The id of option $option (0-based) of question $question. */
function quizOptionId(int $question, int $option): string
{
    return uuid(2000 + $question * 10 + $option)->toString();
}

/**
 * @param  list<array{question: int, prompt: string, options: list<string>, correct: int, explanation: string}>  $questions
 * @return list<array<string, mixed>>
 */
function questionSetJson(array $questions): array
{
    $rows = [];

    foreach ($questions as $position => $question) {
        $options = [];

        foreach ($question['options'] as $index => $label) {
            $options[] = ['option_id' => quizOptionId($question['question'], $index), 'position' => $index + 1, 'label' => ['nl' => $label, 'en' => $label]];
        }

        $rows[] = [
            'question_id' => quizId($question['question']),
            'position' => $position + 1,
            'prompt' => ['nl' => $question['prompt'], 'en' => 'EN: '.$question['prompt']],
            'explanation' => ['nl' => $question['explanation'], 'en' => 'EN: '.$question['explanation']],
            'correct_option_id' => quizOptionId($question['question'], $question['correct']),
            'options' => $options,
        ];
    }

    return $rows;
}

function seedLessonQuiz(Id $lessonId): void
{
    DB::connection('enrollment')->table('enrollment_question_sets')->updateOrInsert(
        ['owner_type' => 'lesson', 'owner_id' => $lessonId->toString()],
        [
            'course_id' => uuid(2)->toString(),
            'pass_mark' => null,
            'questions' => json_encode(questionSetJson([
                ['question' => 1, 'prompt' => 'Wat is de eerste stap?', 'options' => ['Veiligheid', 'Reanimatie', 'Bellen'], 'correct' => 0, 'explanation' => 'Eerst kijk je of de plek veilig is.'],
                ['question' => 2, 'prompt' => 'Hoe vaak per minuut?', 'options' => ['60', '100', '140'], 'correct' => 1, 'explanation' => 'Honderd tot honderdtwintig compressies.'],
            ])),
            'version' => 1,
            'source_event_id' => uuid(970)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}

function seedExam(Id $courseId): void
{
    DB::connection('enrollment')->table('enrollment_question_sets')->updateOrInsert(
        ['owner_type' => 'course', 'owner_id' => $courseId->toString()],
        [
            'course_id' => $courseId->toString(),
            'pass_mark' => 70,
            'questions' => json_encode(questionSetJson([
                ['question' => 11, 'prompt' => 'Wat is de hulpverleningsketen?', 'options' => ['Vijf stappen', 'Drie stappen', 'Twee stappen'], 'correct' => 0, 'explanation' => 'De keten heeft vijf stappen.'],
                ['question' => 12, 'prompt' => 'Wanneer start je reanimatie?', 'options' => ['Altijd', 'Bij bewusteloosheid zonder ademhaling', 'Nooit'], 'correct' => 1, 'explanation' => 'Zonder normale ademhaling begin je.'],
            ])),
            'version' => 1,
            'source_event_id' => uuid(971)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}

function enrolForQuiz(Id $learnerId, string $name = 'Anna de Vries'): Enrollment
{
    $enrollment = Enrollment::enroll(uuid(3), $learnerId, learnerName($name), uuid(2), [uuid(10), uuid(11)], [], at('2026-01-01 09:00:00'));

    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();

    return $enrollment;
}

it('shows the questions of a lesson and never the answer', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    // The quiz lives on the lesson it asks about (PR 19d: one lesson per page).
    $response = $this->actingAs($trainee, 'trainee')->get('/mijn-cursussen/'.uuid(2)->toString().'/les/1');

    $response->assertOk()
        ->assertSee('Wat is de eerste stap?')
        ->assertSee('Veiligheid')
        ->assertSee('20 minuten');

    // The page carries the questions and not the key: no marker says which option is right,
    // and the explanation stays behind until the attempt is scored.
    expect($response->getContent())->not->toContain('Eerst kijk je of de plek veilig is.')
        ->and($response->getContent())->not->toContain('correct_option');
});

it('completes the lesson when its quiz is answered, with feedback per question', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(10)->toString().'/quiz', [
            'answers' => [quizId(1) => quizOptionId(1, 1), quizId(2) => quizOptionId(2, 1)],
        ])
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString().'/les/1#quiz');

    expect(DB::connection('enrollment')->table('enrollment_progress')->count())->toBe(1)
        ->and(DB::connection('enrollment')->table('enrollment_attempts')->firstOrFail()->score_basis_points)->toBe(5000);

    // The answer to the attempt is the lesson itself: the verdict, the score and the way
    // on are on that page, without a reload.
    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString().'/les/1')
        ->assertOk()
        ->assertSee('1 van 2 goed')
        ->assertSee('Eerst kijk je of de plek veilig is.')
        ->assertSee('Veiligheid');
});

it('refuses the mark-done button on a lesson that has questions', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(10)->toString())
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString())
        ->assertSessionHasErrors('lesson');

    expect(DB::connection('enrollment')->table('enrollment_progress')->count())->toBe(0);
});

it('refuses a quiz submission that leaves a question blank', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(10)->toString().'/quiz', [
            'answers' => [quizId(1) => quizOptionId(1, 0)],
        ])
        ->assertSessionHasErrors('quiz');
});

it('keeps the exam closed until every lesson is done, and says where to go instead', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString().'/examen')
        ->assertOk()
        ->assertSee(__('trainee.quiz.exam_locked'))
        ->assertDontSee('name="answers[')
        // Closed is not a dead end: the sentence comes with the way back to the lessons.
        ->assertSee(__('trainee.courses.lessons'))
        ->assertSee('href="'.route('learner.courses.show', ['course' => uuid(2)->toString()]).'"', false);
});

it('refuses an exam attempt by name, and the page it lands on offers the way back', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/examen', [
            'answers' => [quizId(11) => quizOptionId(11, 0), quizId(12) => quizOptionId(12, 2)],
        ])
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString().'/examen')
        ->assertSessionHasErrors(['quiz' => __('errors.exam_not_available')]);
});

it('shows a refused exam attempt as a sentence, next to the way back to the lessons', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/examen', [
            'answers' => [quizId(11) => quizOptionId(11, 0), quizId(12) => quizOptionId(12, 2)],
        ]);

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString().'/examen')
        ->assertOk()
        ->assertSee(__('errors.exam_not_available'))
        ->assertSee('href="'.route('learner.courses.show', ['course' => uuid(2)->toString()]).'"', false);
});

it('fails an exam below the pass mark and opens a retry later', function (): void {
    $trainee = aTrainee();
    $enrollment = enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $enrollment->completeLesson(uuid(10), at('2026-01-02 09:00:00'));
    $enrollment->completeLesson(uuid(11), at('2026-01-02 09:30:00'), true);
    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/examen', [
            'answers' => [quizId(11) => quizOptionId(11, 0), quizId(12) => quizOptionId(12, 2)],
        ])
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString().'/examen');

    expect(DB::connection('enrollment')->table('enrollments')->firstOrFail()->status)->toBe('active')
        ->and(DB::connection('enrollment')->table('enrollment_attempts')->firstOrFail()->passed)->toBe(0);

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString().'/examen')
        ->assertOk()
        ->assertSee(__('trainee.quiz.retry_at', ['time' => (new DateTimeImmutable(DB::connection('enrollment')->table('enrollment_attempts')->firstOrFail()->recorded_at))->modify('+15 minutes')->format('Y-m-d H:i')]));
});

it('completes the course and hands the certificate chain its fact when the exam is passed', function (): void {
    $trainee = aTrainee();
    $enrollment = enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $enrollment->completeLesson(uuid(10), at('2026-01-02 09:00:00'));
    $enrollment->completeLesson(uuid(11), at('2026-01-02 09:30:00'), true);
    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/examen', [
            'answers' => [quizId(11) => quizOptionId(11, 0), quizId(12) => quizOptionId(12, 1)],
        ])
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString().'/examen');

    expect(DB::connection('enrollment')->table('enrollments')->firstOrFail()->status)->toBe('completed')
        ->and(DB::connection('enrollment')->table('outbox_messages')->where('event_name', 'enrollment.enrollment_completed')->count())->toBe(1);

    // The result of the exam is on the exam's own page; the course page shows the door.
    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString().'/examen')
        ->assertOk()
        ->assertSee(__('trainee.quiz.passed'))
        ->assertSee(__('trainee.quiz.certificate'));
});

it('renders the lesson and its questions in English when the visitor chose English', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->withSession(['vakproef.locale' => 'en'])
        ->get('/mijn-cursussen/'.uuid(2)->toString().'/les/1')
        ->assertOk()
        ->assertSee('Lesson 1')
        ->assertSee('Content of lesson 1.')
        ->assertSee('EN: Wat is de eerste stap?')
        // Lesson two is closed until lesson one is done, so the button it used to
        // show is the sentence that names lesson one.
        ->assertSee(__('trainee.quiz.locked_lesson', ['lesson' => '1. Lesson 1']));
});

it('refuses the quiz of a lesson that is not open yet, and names the lesson to finish', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));
    seedLessonQuiz(uuid(11));

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(11)->toString().'/quiz', [
            'answers' => [quizId(1) => quizOptionId(1, 0), quizId(2) => quizOptionId(2, 1)],
        ])
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString())
        ->assertSessionHasErrors(['quiz' => __('errors.lesson_out_of_order', ['lesson' => 'Lesson 1'])]);

    // Nothing was written: a refused attempt is not a completed lesson and not a score.
    expect(DB::connection('enrollment')->table('enrollment_progress')->count())->toBe(0)
        ->and(DB::connection('enrollment')->table('enrollment_attempts')->count())->toBe(0);
});

it('lands a refused quiz on the course page, with the sentence and the way back', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));
    seedLessonQuiz(uuid(11));

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(11)->toString().'/quiz', [
            'answers' => [quizId(1) => quizOptionId(1, 0), quizId(2) => quizOptionId(2, 1)],
        ]);

    // A redirect with nothing on the page it lands on is a shrug: the sentence names the
    // lesson to finish first, and the head of the page offers the way back out.
    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString())
        ->assertOk()
        ->assertSee(__('errors.lesson_out_of_order', ['lesson' => 'Lesson 1']))
        ->assertSee('href="'.route('learner.courses.index').'"', false);
});

it('refuses a lesson completion out of order, and lands it on the same page', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(11)->toString())
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString())
        ->assertSessionHasErrors(['lesson' => __('errors.lesson_out_of_order', ['lesson' => 'Lesson 1'])]);

    expect(DB::connection('enrollment')->table('enrollment_progress')->count())->toBe(0);
});

it('opens the next lesson as soon as the one before it is done', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(10)->toString().'/quiz', [
            'answers' => [quizId(1) => quizOptionId(1, 0), quizId(2) => quizOptionId(2, 1)],
        ])
        ->assertRedirect();

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString())
        ->assertOk()
        // Lesson two is a door now, not a sentence about waiting for lesson one.
        ->assertSee('/mijn-cursussen/'.uuid(2)->toString().'/les/2', false)
        ->assertDontSee(__('trainee.quiz.locked_lesson', ['lesson' => '1. Les 1']));
});

it('names the question that was left unanswered when the server refuses it', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(10)->toString().'/quiz', [
            'answers' => [quizId(1) => quizOptionId(1, 0)],
        ])
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString())
        ->assertSessionHasErrors(['quiz' => __('errors.answer_incomplete', ['question' => 2])]);

    expect(DB::connection('enrollment')->table('enrollment_progress')->count())->toBe(0);
});

/** A lesson quiz with four questions, so "all four" and "three of four" are different answers. */
function seedFourQuestionQuiz(Id $lessonId): void
{
    $questions = [];

    foreach (range(1, 4) as $number) {
        $questions[] = [
            'question' => $number,
            'prompt' => 'Vraag '.$number.'?',
            'options' => ['Goed', 'Fout', 'Ook fout'],
            'correct' => 0,
            'explanation' => 'Uitleg bij vraag '.$number.'.',
        ];
    }

    DB::connection('enrollment')->table('enrollment_question_sets')->updateOrInsert(
        ['owner_type' => 'lesson', 'owner_id' => $lessonId->toString()],
        [
            'course_id' => uuid(2)->toString(),
            'pass_mark' => null,
            'questions' => json_encode(questionSetJson($questions)),
            'version' => 1,
            'source_event_id' => uuid(972)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}

it('scores a quiz where every question is answered', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));
    seedFourQuestionQuiz(uuid(10));

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(10)->toString().'/quiz', [
            'answers' => [
                quizId(1) => quizOptionId(1, 0),
                quizId(2) => quizOptionId(2, 0),
                quizId(3) => quizOptionId(3, 0),
                quizId(4) => quizOptionId(4, 0),
            ],
        ])
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString().'/les/1#quiz');

    expect(DB::connection('enrollment')->table('enrollment_attempts')->value('score_basis_points'))->toBe(10000)
        ->and(DB::connection('enrollment')->table('enrollment_attempts')->count())->toBe(1);
});

it('scores three of four and still records the attempt', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));
    seedFourQuestionQuiz(uuid(10));

    $this->actingAs($trainee, 'trainee')
        ->post('/mijn-cursussen/'.uuid(2)->toString().'/lessen/'.uuid(10)->toString().'/quiz', [
            'answers' => [
                quizId(1) => quizOptionId(1, 0),
                quizId(2) => quizOptionId(2, 0),
                quizId(3) => quizOptionId(3, 0),
                quizId(4) => quizOptionId(4, 1),
            ],
        ])
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString().'/les/1#quiz');

    expect(DB::connection('enrollment')->table('enrollment_attempts')->value('score_basis_points'))->toBe(7500);
});
