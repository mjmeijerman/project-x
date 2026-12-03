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

    $response = $this->actingAs($trainee, 'trainee')->get('/mijn-cursussen/'.uuid(2)->toString());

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
        ->assertRedirect('/mijn-cursussen/'.uuid(2)->toString());

    expect(DB::connection('enrollment')->table('enrollment_progress')->count())->toBe(1)
        ->and(DB::connection('enrollment')->table('enrollment_attempts')->firstOrFail()->score_basis_points)->toBe(5000);

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString())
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

it('keeps the exam closed until every lesson is done', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString().'/examen')
        ->assertOk()
        ->assertSee(__('trainee.quiz.exam_locked'))
        ->assertDontSee('name="answers[');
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

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString())
        ->assertOk()
        ->assertSee(__('trainee.quiz.passed'))
        ->assertSee(__('trainee.quiz.certificate'));
});

it('renders the lesson and its questions in English when the visitor chose English', function (): void {
    $trainee = aTrainee();
    enrolForQuiz(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->withSession(['vakproef.locale' => 'en'])
        ->get('/mijn-cursussen/'.uuid(2)->toString())
        ->assertOk()
        ->assertSee('First aid in practice')
        ->assertSee('Content of lesson 1.')
        ->assertSee('EN: Wat is de eerste stap?')
        ->assertSee('Mark as done', false);
});
