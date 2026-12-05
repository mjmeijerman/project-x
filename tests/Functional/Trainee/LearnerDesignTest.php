<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Event\AppearanceChangeRequested;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Domain\Instance\Instance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/*
 * The learner's screens as a designed product, not as styled markup: one heading, one
 * primary action, the tokens on the page, the logo where a brand belongs, and a quiz
 * that asks one question at a time.
 *
 * The narrow screen and the keyboard focus ring are CSS, so they are pinned in the
 * stylesheet itself (the last test) instead of in a rendered page.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    Storage::fake('public');

    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');
    seedDesignContent();
    seedDesignQuiz(uuid(10));
    seedDesignExam(uuid(2));
});

function seedDesignContent(): void
{
    $now = '2026-01-01 09:00:00';

    DB::connection('enrollment')->table('enrollment_course_content')->updateOrInsert(
        ['course_id' => uuid(2)->toString()],
        [
            'title' => json_encode(['nl' => 'EHBO voor de praktijk', 'en' => 'First aid in practice']),
            'summary' => json_encode(['nl' => 'Een korte cursus.', 'en' => 'A short course.']),
            'version' => 1,
            'source_event_id' => uuid(951)->toString(),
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
                'source_event_id' => uuid(961 + $position)->toString(),
                'updated_at' => $now,
            ],
        );
    }
}

/** Two questions, so "one at a time" is a claim a test can check; one, so the count line can be. */
function seedDesignQuiz(Id $lessonId, int $count = 2): void
{
    DB::connection('enrollment')->table('enrollment_question_sets')->updateOrInsert(
        ['owner_type' => 'lesson', 'owner_id' => $lessonId->toString()],
        [
            'course_id' => uuid(2)->toString(),
            'pass_mark' => null,
            'questions' => json_encode(array_slice([
                [
                    'question_id' => uuid(1001)->toString(),
                    'position' => 1,
                    'prompt' => ['nl' => 'Wat is de eerste stap?', 'en' => 'What is the first step?'],
                    'explanation' => ['nl' => 'Eerst kijk je of de plek veilig is.', 'en' => 'First you check the scene.'],
                    'correct_option_id' => uuid(2001)->toString(),
                    'options' => [
                        ['option_id' => uuid(2001)->toString(), 'position' => 1, 'label' => ['nl' => 'De plek veilig maken.', 'en' => 'Make the scene safe.']],
                        ['option_id' => uuid(2002)->toString(), 'position' => 2, 'label' => ['nl' => 'Meteen reanimeren.', 'en' => 'Start compressions.']],
                    ],
                ],
                [
                    'question_id' => uuid(1002)->toString(),
                    'position' => 2,
                    'prompt' => ['nl' => 'Hoe vaak per minuut?', 'en' => 'How often per minute?'],
                    'explanation' => ['nl' => 'Honderd tot honderdtwintig compressies.', 'en' => 'A hundred to a hundred and twenty.'],
                    'correct_option_id' => uuid(2004)->toString(),
                    'options' => [
                        ['option_id' => uuid(2003)->toString(), 'position' => 1, 'label' => ['nl' => '60 keer.', 'en' => '60 times.']],
                        ['option_id' => uuid(2004)->toString(), 'position' => 2, 'label' => ['nl' => '100 keer.', 'en' => '100 times.']],
                    ],
                ],
            ], 0, $count)),
            'version' => 1,
            'source_event_id' => uuid(971)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}

/** The final exam, course-owned, so the exam page has something to ask. */
function seedDesignExam(Id $courseId): void
{
    DB::connection('enrollment')->table('enrollment_question_sets')->updateOrInsert(
        ['owner_type' => 'course', 'owner_id' => $courseId->toString()],
        [
            'course_id' => $courseId->toString(),
            'pass_mark' => 70,
            'questions' => json_encode([
                [
                    'question_id' => uuid(1011)->toString(),
                    'position' => 1,
                    'prompt' => ['nl' => 'Wat is de hulpverleningsketen?', 'en' => 'What is the chain of survival?'],
                    'explanation' => ['nl' => 'De keten heeft vijf stappen.', 'en' => 'The chain has five steps.'],
                    'correct_option_id' => uuid(2011)->toString(),
                    'options' => [
                        ['option_id' => uuid(2011)->toString(), 'position' => 1, 'label' => ['nl' => 'Vijf stappen', 'en' => 'Five steps']],
                        ['option_id' => uuid(2012)->toString(), 'position' => 2, 'label' => ['nl' => 'Drie stappen', 'en' => 'Three steps']],
                    ],
                ],
            ]),
            'version' => 1,
            'source_event_id' => uuid(972)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}

/** One issued certificate, so the list has a card and therefore one primary action. */
function seedDesignCertificate(Id $learnerId): void
{
    DB::connection('certification')->table('certificates')->insert([
        'id' => uuid(71)->toString(),
        'number' => 'CERT-2026-000124',
        'learner_id' => $learnerId->toString(),
        'learner_name' => 'Anna de Vries',
        'course_id' => uuid(2)->toString(),
        'course_title' => 'EHBO voor de praktijk',
        'issued_at' => '2026-02-01 09:00:00',
    ]);
}

function designEnrolment(Id $learnerId): Enrollment
{
    $enrollment = Enrollment::enroll(uuid(3), $learnerId, learnerName('Anna de Vries'), uuid(2), [uuid(10), uuid(11)], [], at('2026-01-01 09:00:00'));

    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();

    return $enrollment;
}

/**
 * Saves the shipped appearance with one change, the way the panel's Save button does.
 *
 * @param  array<string, mixed>  $overrides
 */
function saveDesignAppearance(array $overrides = []): void
{
    $instance = app(Instance::class);

    event(new AppearanceChangeRequested(
        Id::generate(),
        new DateTimeImmutable('now'),
        $instance->slug,
        ThemeTokens::fromArray(array_merge(config('theme'), $overrides, ['instance' => $instance->slug])),
    ));
}

/** @return array<string, string> */
function designPages(): array
{
    return [
        'courses' => '/mijn-cursussen',
        'course' => '/mijn-cursussen/'.uuid(2)->toString(),
        'lesson' => '/mijn-cursussen/'.uuid(2)->toString().'/les/1',
        'certificates' => '/mijn-certificaten',
        'exam' => '/mijn-cursussen/'.uuid(2)->toString().'/examen',
        'login' => '/login',
    ];
}

it('gives every learner screen one heading, the tokens and a way past the menu', function (string $url): void {
    $trainee = aTrainee();
    designEnrolment(Id::fromString((string) $trainee->getKey()));
    seedDesignCertificate(Id::fromString((string) $trainee->getKey()));

    $html = $this->actingAs($trainee, 'trainee')->get($url)->assertOk()->getContent() ?: '';

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and($html)->toContain('--vakproef-primary')
        ->and($html)->toContain('id="main"')
        ->and($html)->toContain(__('trainee.shell.skip'))
        ->and($html)->toContain('class="vp"');
})->with(fn (): array => array_values(designPages()));

it('gives every learner screen exactly one primary action', function (string $url): void {
    $trainee = aTrainee();
    designEnrolment(Id::fromString((string) $trainee->getKey()));
    seedDesignCertificate(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->get($url)
        ->assertOk()
        ->assertSee('button--primary', false);

    $html = $this->actingAs($trainee, 'trainee')->get($url)->getContent() ?: '';

    expect(substr_count($html, 'button--primary'))->toBe(1);
})->with(fn (): array => array_values(designPages()));

it('shows a course as a card with its progress line and a bar that carries the numbers', function (): void {
    $trainee = aTrainee();
    designEnrolment(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen')
        ->assertOk()
        ->assertSee(__('trainee.courses.progress_line', ['done' => 0, 'total' => 2]))
        ->assertSee('role="progressbar"', false)
        ->assertSee('aria-valuemax="2"', false)
        ->assertSee('aria-valuenow="0"', false)
        ->assertSee(__('trainee.courses.continue'));
});

it('puts every question on one page, with the count and one button at the end', function (): void {
    $trainee = aTrainee();
    designEnrolment(Id::fromString((string) $trainee->getKey()));

    // The quiz belongs to the lesson it asks about, and a lesson has its own page since
    // PR 19d: that is where a trainee answers it.
    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString().'/les/1')
        ->assertOk()
        ->assertSee('data-quiz', false)
        // Both questions are rendered, each in its own fieldset, and nothing is hidden
        // behind a step: a question nobody can see cannot be answered.
        ->assertSee('data-quiz-question="1"', false)
        ->assertSee('data-quiz-question="2"', false)
        ->assertDontSee('data-quiz-step', false)
        ->assertDontSee(__('trainee.quiz.next'))
        // The live line says how much is left, and the button is in the markup so the
        // form is answerable without javascript; javascript keeps it out of sight until
        // the last answer is given.
        ->assertSee(__('trainee.quiz.answered', ['answered' => 0, 'total' => 2]))
        ->assertSee(trans_choice('trainee.quiz.remaining', 2))
        ->assertSee('aria-live="polite"', false)
        ->assertSee('data-quiz-submit', false)
        ->assertSee(__('trainee.quiz.submit'));
});

it('counts a one-question lesson in the singular', function (): void {
    seedDesignQuiz(uuid(10), 1);

    $trainee = aTrainee();
    designEnrolment(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString().'/les/1')
        ->assertOk()
        // The count line is a plural: a lesson with one question read "Nog 1 vragen te
        // gaan", and the sentence the browser writes carries the same hole.
        ->assertSee('Nog 1 vraag te gaan')
        ->assertSee('data-remaining-one-template="Nog __COUNT__ vraag te gaan"', false)
        ->assertSee('data-remaining-template="Nog __COUNT__ vragen te gaan"', false)
        ->assertDontSee('Nog 1 vragen te gaan');
});

it('shows the logo in the header at the height token, from the brand route', function (): void {
    Storage::disk('public')->put('brand/'.app(Instance::class)->slug.'/logo-128.png', 'png');
    saveDesignAppearance(['logo' => 'brand/'.app(Instance::class)->slug.'/logo-128.png']);

    $trainee = aTrainee();
    designEnrolment(Id::fromString((string) $trainee->getKey()));

    $this->actingAs($trainee, 'trainee')
        ->get('/mijn-cursussen')
        ->assertOk()
        ->assertSee('/brand/'.app(Instance::class)->slug.'/logo-128.png', false)
        ->assertSee('class="logo"', false)
        ->assertSee('--vakproef-logo-height: 48px', false);
});

it('designs the invitation page the same way, with one heading and one button', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', 'een-ontwerp-uitnodiging', now()->addDay()->toDateTimeString());

    $html = $this->get('/uitnodiging/een-ontwerp-uitnodiging')->assertOk()->getContent() ?: '';

    expect(substr_count($html, '<h1'))->toBe(1)
        ->and(substr_count($html, 'button--primary'))->toBe(1)
        ->and($html)->toContain('--vakproef-primary')
        ->and($html)->toContain(__('trainee.shell.skip'));
});

it('keeps the narrow screen and the keyboard in the stylesheet', function (): void {
    $css = file_get_contents(resource_path('views/components/shell/styles.blade.php'));

    expect($css)
        ->toContain('@media (max-width: 40rem)')
        ->toContain(':focus-visible')
        ->toContain('grid-template-columns: 1fr')
        ->toContain('overflow-wrap: anywhere');
});
