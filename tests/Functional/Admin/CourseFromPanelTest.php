<?php

declare(strict_types=1);

use App\Filament\Resources\CourseResource\Pages\ListCourses;
use App\Filament\Resources\CourseResource\Pages\ViewCourse;
use App\Filament\Support\QuestionSheet;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Infrastructure\Mail\InvitationMail;

/*
 * A whole course, built in the panel and finished by a trainee - no seeder anywhere.
 *
 * This is the test the spec asks for: an admin creates the course, adds two lessons,
 * writes their text in Dutch and English, authors three questions on the first lesson and
 * a two-question final exam with a pass mark, publishes, and invites one trainee. The
 * trainee opens the invitation, chooses a password, signs in, answers the quiz, marks the
 * second lesson done, passes the exam, and holds a certificate.
 *
 * Everything between the panel and the learner goes the way it goes in production: the
 * catalog outbox, the trainee outbox, and the enrollment outbox.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    Filament::setCurrentPanel('admin');

    Mail::fake();
});

/**
 * @param  list<string>  $labels
 * @return array<string, mixed>
 */
function panelRow(string $prompt, array $labels, int $correct): array
{
    $options = [];

    foreach ($labels as $index => $label) {
        $options[] = [
            'label_nl' => $label,
            'label_en' => 'EN: '.$label,
            'correct' => $index === $correct,
        ];
    }

    return [
        'prompt_nl' => $prompt,
        'prompt_en' => 'EN: '.$prompt,
        'explanation_nl' => 'Uitleg bij '.$prompt,
        'explanation_en' => 'Explanation of '.$prompt,
        'options' => $options,
    ];
}

it('builds a whole course in the panel and hands a trainee its certificate', function (): void {
    $admin = anAdmin();

    // 1. The course, and the two lessons it is made of.
    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('create')->table(), data: ['code' => 'EHBO-1', 'title_nl' => 'EHBO voor de praktijk', 'title_en' => 'First aid in practice'])
        ->assertHasNoActionErrors();

    $course = CourseRecord::query()->where('code', 'EHBO-1')->firstOrFail();

    foreach (['Reanimatie', 'De hulpverleningsketen'] as $title) {
        Livewire::actingAs($admin, 'admin')
            ->test(ListCourses::class)
            ->callAction(TestAction::make('addLesson')->table($course), data: ['title' => $title])
            ->assertHasNoActionErrors();
    }

    /** @var list<stdClass> $lessons */
    $lessons = DB::connection('catalog')->table('course_lessons')->orderBy('position')->get()->all();
    $first = Id::fromString((string) $lessons[0]->id);
    $second = Id::fromString((string) $lessons[1]->id);

    expect($lessons)->toHaveCount(2);

    // 2. The text of the course and of both lessons, in both languages.
    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('courseContent', data: [
            'title_nl' => 'EHBO voor de praktijk',
            'summary_nl' => 'Leer reanimeren in twee lessen.',
            'title_en' => 'First aid in practice',
            'summary_en' => 'Learn to resuscitate in two lessons.',
        ])
        ->assertHasNoActionErrors();

    foreach ([[$first, 'Reanimatie', 'Resuscitation'], [$second, 'De hulpverleningsketen', 'The chain of survival']] as [$lessonId, $titleNl, $titleEn]) {
        Livewire::actingAs($admin, 'admin')
            ->test(ViewCourse::class, ['record' => $course->id])
            ->callAction('lessonContent', data: [
                'lesson_id' => $lessonId->toString(),
                'title_nl' => $titleNl,
                'body_nl' => 'De inhoud van '.$titleNl.'.',
                'title_en' => $titleEn,
                'body_en' => 'The body of '.$titleEn.'.',
                'minutes' => 15,
            ])
            ->assertHasNoActionErrors();
    }

    // 3. Three questions on the first lesson, and a two-question exam at 70 percent.
    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('questions', data: ['owner' => $first->toString(), 'questions' => [
            panelRow('Wat doe je eerst bij een slachtoffer?', ['De plek veilig maken', 'Direct reanimeren', 'Water halen'], 0),
            panelRow('Hoe vaak per minuut druk je?', ['Zestig keer', 'Honderd keer', 'Honderdveertig keer'], 1),
            panelRow('Wanneer stop je met reanimeren?', ['Nooit', 'Als de hulpdiensten het overnemen', 'Na vijf minuten'], 1),
        ]])
        ->assertHasNoActionErrors();

    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('questions', data: ['owner' => 'exam', 'pass_mark' => 70, 'questions' => [
            panelRow('Wat is de hulpverleningsketen?', ['Vijf stappen', 'Drie stappen'], 0),
            panelRow('Wanneer start je reanimatie?', ['Altijd', 'Bij bewusteloosheid zonder normale ademhaling'], 1),
        ]])
        ->assertHasNoActionErrors();

    // 4. Publish, and let the catalog outbox reach Enrollment's projection.
    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('publish')->table($course))
        ->assertHasNoActionErrors();

    expect((string) DB::connection('catalog')->table('courses')->where('id', $course->id)->value('status'))->toBe('published');

    Artisan::call('catalog:outbox:relay');

    expect(DB::connection('enrollment')->table('enrollment_question_sets')->count())->toBe(2)
        ->and(DB::connection('enrollment')->table('course_curriculum')->count())->toBe(1);

    // 5. Invite one trainee, and let the trainee outbox reserve the seat.
    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('invite')->table($course), data: ['name' => 'Anna de Vries', 'email' => 'anna@example.com'])
        ->assertHasNoActionErrors();

    // No relay command here: the panel publishes the reservation inside the request
    // that sends the invitation, so the seat exists the moment the confirmation shows.
    // The assertion that used to need a relay is now the assertion that it does not.
    expect(DB::connection('enrollment')->table('enrollments')->count())->toBe(1);

    $url = null;

    Mail::assertSent(InvitationMail::class, function (InvitationMail $mail) use (&$url): bool {
        $url = $mail->url;

        return true;
    });

    $path = parse_url((string) $url, PHP_URL_PATH);
    $token = basename((string) $path);

    // 6. The trainee chooses a password and is signed in by it, on the course the
    // invitation reserved. No second form asking for the secret typed twice a moment ago.
    $this->post('/uitnodiging/'.$token, [
        'password' => 'een-heel-lang-wachtwoord',
        'password_confirmation' => 'een-heel-lang-wachtwoord',
    ])->assertRedirect('/mijn-cursussen/'.$course->id);

    // The account is signed in and its second factor is the next page it would see; the
    // enrolment itself is proven in tests/Functional/Auth/TwoFactorTest.php.
    $this->passSecondFactor();

    // 7. The learner reads the course as a list, opens lesson one, answers its quiz and
    // marks the second lesson done - each on its own page.
    $this->get('/mijn-cursussen/'.$course->id)
        ->assertOk()
        ->assertSee('Reanimatie')
        ->assertSee('De hulpverleningsketen')
        ->assertSee('/mijn-cursussen/'.$course->id.'/les/1', false);

    $this->get('/mijn-cursussen/'.$course->id.'/les/1')
        ->assertOk()
        ->assertSee('De inhoud van Reanimatie.')
        ->assertSee('Wat doe je eerst bij een slachtoffer?');

    $questions = DB::connection('enrollment')->table('enrollment_question_sets')
        ->where('owner_type', 'lesson')
        ->where('owner_id', $first->toString())
        ->value('questions');

    /** @var list<array<string, mixed>> $asked */
    $asked = json_decode((string) $questions, true);

    $answers = [];

    foreach ($asked as $question) {
        $answers[(string) $question['question_id']] = (string) $question['correct_option_id'];
    }

    $this->post('/mijn-cursussen/'.$course->id.'/lessen/'.$first->toString().'/quiz', ['answers' => $answers])
        ->assertRedirect('/mijn-cursussen/'.$course->id.'/les/1#quiz');

    $this->post('/mijn-cursussen/'.$course->id.'/lessen/'.$second->toString())
        ->assertRedirect('/mijn-cursussen/'.$course->id.'/les/2');

    expect(DB::connection('enrollment')->table('enrollment_progress')->count())->toBe(2);

    // 8. The exam: two questions, both right, above the pass mark the panel set.
    $exam = DB::connection('enrollment')->table('enrollment_question_sets')
        ->where('owner_type', 'course')
        ->where('owner_id', $course->id)
        ->value('questions');

    /** @var list<array<string, mixed>> $examQuestions */
    $examQuestions = json_decode((string) $exam, true);

    $examAnswers = [];

    foreach ($examQuestions as $question) {
        $examAnswers[(string) $question['question_id']] = (string) $question['correct_option_id'];
    }

    $this->get('/mijn-cursussen/'.$course->id.'/examen')
        ->assertOk()
        ->assertSee('Wat is de hulpverleningsketen?');

    $this->post('/mijn-cursussen/'.$course->id.'/examen', ['answers' => $examAnswers])
        ->assertRedirect('/mijn-cursussen/'.$course->id.'/examen');

    expect((string) DB::connection('enrollment')->table('enrollments')->value('status'))->toBe('completed');

    // 9. The certificate: Enrollment hands the fact over, Certification issues it.
    Artisan::call('outbox:relay');

    $certificate = DB::connection('certification')->table('certificates')->first();

    if (! $certificate instanceof stdClass) {
        throw new RuntimeException('Passing the exam issued no certificate.');
    }

    $number = (string) $certificate->number;

    $this->get('/mijn-cursussen/'.$course->id.'/examen')
        ->assertOk()
        ->assertSee(__('trainee.quiz.passed'));

    $this->get('/mijn-certificaten')
        ->assertOk()
        ->assertSee((string) $certificate->number)
        ->assertSee('EHBO voor de praktijk');
});

it('serves the exam the panel configured with the pass mark it was given', function (): void {
    $admin = anAdmin();

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('create')->table(), data: ['code' => 'EHBO-2', 'title_nl' => 'EHBO herhaling', 'title_en' => 'First aid refresher'])
        ->assertHasNoActionErrors();

    $course = CourseRecord::query()->where('code', 'EHBO-2')->firstOrFail();

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('addLesson')->table($course), data: ['title' => 'Herhaling'])
        ->assertHasNoActionErrors();

    $lesson = DB::connection('catalog')->table('course_lessons')->firstOrFail();

    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('questions', data: ['owner' => 'exam', 'pass_mark' => 80, 'questions' => [
            panelRow('Wat is de hulpverleningsketen?', ['Vijf stappen', 'Drie stappen'], 0),
        ]])
        ->assertHasNoActionErrors();

    Artisan::call('catalog:outbox:relay');

    // The pass mark is course data, not a constant: the difference shows up in Enrollment
    // as the number the exam asks for, and in the panel as the number it opens with.
    expect((int) DB::connection('enrollment')->table('enrollment_question_sets')
        ->where('owner_id', $course->id)
        ->value('pass_mark'))->toBe(80)
        ->and(app(QuestionSheet::class)->defaults(Id::fromString($course->id), 'exam')['pass_mark'])->toBe(80)
        ->and($lesson->course_id)->toBe($course->id);
});
