<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Account\RecoveryCodes;
use Vakproef\Shared\Domain\Account\TotpVerifier;
use Vakproef\Shared\Domain\Account\TwoFactorAccounts;
use Vakproef\Shared\Domain\Account\TwoFactorMethod;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Domain\Translation\Locale;
use Vakproef\Shared\Domain\Translation\TranslationKey;
use Vakproef\Shared\Infrastructure\Http\VisitorPreferences;
use Vakproef\Shared\Infrastructure\Translation\TranslationOverrideWriter;

/*
 * Who built the product, said on every page a person can reach.
 *
 * The credit is one line in the footer of the shell, and it names the *domain* rather than
 * the person: `markmeijerman.nl` is the address a reader can open and remember. The
 * assertions here are the ways it can be wrong: it can be missing from a page a learner, a
 * stranger or an admin sees, it can lose the link that makes it a credit, it can leak into
 * a page whose anchor must point here, and it can read in the wrong language - somebody who
 * switched to English meets an English line, not a Dutch one under an English footer.
 *
 * The pages are enumerated, one by one, instead of "somewhere on the site": a footer that
 * is added to a layout covers the pages that use that layout and misses the ones that do
 * not, which is exactly how the panel had none.
 *
 * The footer is `.shell-footer`, the brand line's own element, and the credit is a second
 * line in it: the instance stays the subject of its own footer.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptyTraineeSchema();
    emptySharedSchema();

    app()->setLocale('nl');
});

const CREDIT_URL = 'https://markmeijerman.nl';

/** The words in front of the address, per locale, so "present" cannot be a substring of something else. */
const CREDIT_WORDS = ['nl' => 'Gebouwd door', 'en' => 'Built by'];

/** The shipped line, anchor and all, so a test that compares the page to the key is honest. */
function creditLine(): string
{
    return (string) __('trainee.shell.credit');
}

/** One published course with two lessons, and a learner holding a seat in it. */
function creditCourse(): Id
{
    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');

    // The exam page answers 404 without a question set: it is a page about an exam.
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

    return uuid(2);
}

/** Puts one learner in that course, the way the invitation chain does. */
function creditSeat(Id $learnerId, Id $courseId): void
{
    $enrollment = Enrollment::enroll(
        uuid(3),
        $learnerId,
        learnerName('Anna de Vries'),
        $courseId,
        [uuid(10), uuid(11)],
        [],
        at('2026-01-01 09:00:00'),
    );

    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();
}

/**
 * Every page in the set, opened in both locales: the words in the reader's language and
 * the same href, and never the anchor's address spelled as a name.
 *
 * @param  array<string, string>  $pages
 */
function creditExpectOnPages(array $pages): void
{
    foreach (CREDIT_WORDS as $locale => $words) {
        foreach ($pages as $name => $url) {
            $response = test()
                ->withCookie(VisitorPreferences::LOCALE_COOKIE, $locale)
                ->get($url)
                ->assertSee($words, false)
                ->assertSee('href="'.CREDIT_URL.'"', false);

            // Named, so a page that answers 500 is a page this test points at.
            expect($response->status())->toBe(200, "The {$name} page ({$locale}) answers {$response->status()}.");

            $html = (string) $response->getContent();

            // One line, one credit: a second copy on the page is a second answer to one
            // question, and this counts the anchor the credit is made of.
            expect(substr_count($html, 'href="'.CREDIT_URL.'"'))->toBe(1, "The {$name} page ({$locale}) carries the credit more than once.");
        }
    }
}

it('ships the credit as one value: the sentence around a real anchor, naming the domain', function (): void {
    // One value, so the address cannot drift away from the link it belongs to, and an
    // anchor a reader can open in a new tab without handing the page a handle on this one.
    expect(creditLine())
        ->toContain('Gebouwd door <a href="'.CREDIT_URL.'" target="_blank" rel="noopener noreferrer">markmeijerman.nl</a>');

    app()->setLocale('en');

    expect(creditLine())
        ->toContain('Built by <a href="'.CREDIT_URL.'" target="_blank" rel="noopener noreferrer">markmeijerman.nl</a>');
});

it('credits the builder on the front door, in the footer, under the brand line', function (): void {
    $response = $this->get('/');

    $response->assertOk()
        ->assertSee(creditLine(), false)
        ->assertSee('href="'.CREDIT_URL.'"', false)
        ->assertSee('rel="noopener noreferrer"', false);

    $html = (string) $response->getContent();

    $footerStart = strpos($html, '<footer class="shell-footer">');
    $footerEnd = strpos($html, '</footer>');
    $brand = strpos($html, __('app.staff'));
    $credit = strpos($html, 'Gebouwd door');

    expect($footerStart)->not->toBeFalse()
        ->and($footerEnd)->not->toBeFalse()
        ->and($credit)->not->toBeFalse()
        // Inside the footer the page already had, after the brand and its door.
        ->and((int) $credit)->toBeGreaterThan((int) $footerStart)
        ->and((int) $credit)->toBeGreaterThan((int) $brand)
        ->and((int) $credit)->toBeLessThan((int) $footerEnd)
        // One footer, one credit: a second copy is a second answer to one question.
        ->and(substr_count($html, CREDIT_URL))->toBe(1);
});

it('credits the builder on every page the learner shell carries', function (): void {
    $course = creditCourse();
    $trainee = aTrainee();
    creditSeat(Id::fromString((string) $trainee->getKey()), $course);

    test()->actingAs($trainee, 'trainee');

    creditExpectOnPages([
        'course index' => route('learner.courses.index'),
        'course' => route('learner.courses.show', ['course' => $course->toString()]),
        'lesson' => route('learner.lessons.show', ['course' => $course->toString(), 'lesson' => 1]),
        'exam' => route('learner.exam.show', ['course' => $course->toString()]),
        'certificates' => route('learner.certificates.index'),
    ]);
});

it('credits the builder on every page somebody without a session can open', function (): void {
    anInvitedTrainee(uuid(1), 'anna@example.com', str_repeat('a', 64), '2026-02-01 09:00:00');

    creditExpectOnPages([
        'sign-in' => route('login'),
        'invitation request' => route('trainee.invitation.request'),
        'invitation accept' => route('trainee.invitation.show', ['token' => str_repeat('a', 64)]),
        'forgotten password' => route('password.request.show'),
        'set a new password' => route('password.reset.show', ['token' => str_repeat('a', 64)]),
        "an admin's first sign-in" => route('admin.invitation.show', ['token' => str_repeat('a', 64)]),
    ]);
});

it('credits the builder on the second factor, halfway through a sign-in', function (): void {
    $trainee = aTrainee();
    $secret = TotpVerifier::secretFromSeed('vakproef-demo:anna@example.com');

    app(TwoFactorAccounts::class)->enrol(
        Audience::Trainee,
        (string) $trainee->getKey(),
        TwoFactorMethod::App,
        $secret,
        new DateTimeImmutable('now', new DateTimeZone('UTC')),
        array_map(static fn (string $code): string => RecoveryCodes::hash($code), ['ABCDE-FGHJK']),
    );

    $this->post('/login', ['email' => 'anna@example.com', 'password' => 'een-heel-lang-wachtwoord'])
        ->assertRedirect(route('two_factor.show'));

    creditExpectOnPages([
        'second factor' => route('two_factor.show'),
    ]);
});

it('reads in the visitor\'s own language', function (): void {
    $english = 'Built by <a href="'.CREDIT_URL.'" target="_blank" rel="noopener noreferrer">markmeijerman.nl</a>';

    $this->withCookie(VisitorPreferences::LOCALE_COOKIE, 'en')
        ->get('/')
        ->assertOk()
        ->assertSee($english, false)
        ->assertDontSee('Gebouwd door', false)
        ->assertSee('href="'.CREDIT_URL.'"', false);

    $this->withCookie(VisitorPreferences::LOCALE_COOKIE, 'en')
        ->get(route('login'))
        ->assertOk()
        ->assertSee($english, false)
        ->assertDontSee('Gebouwd door', false);
});

it('keeps the credit out of a certificate, which is a certificate', function (): void {
    // The public verification page names the certificate number and nothing else: an
    // employer holding a reference reads a document, not a brochure. The learner's own
    // certificate list is a page of the shell and carries the credit like every other.
    $html = (string) $this->get('/certificates/BESTAAT-NIET')->getContent();

    expect($html)->not->toContain(CREDIT_URL)
        ->and($html)->not->toContain('markmeijerman.nl');
});

it('lets an admin translate the line without letting it put markup on the page', function (): void {
    // An override is text and the panel's translation form is a textarea, so rendering an
    // override as markup is the hole the style editor already refuses to open. The shipped
    // anchor is the only tag this line promotes: an override that spells its own tag shows
    // as words instead of running.
    app(TranslationOverrideWriter::class)->set(
        Locale::fromString('nl'),
        TranslationKey::fromString('trainee.shell.credit'),
        'Gemaakt door <script>alert(1)</script> <a href="https://evil.example">markmeijerman.nl</a>',
    );

    $html = (string) $this->get('/')->assertOk()->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->not->toContain('href="https://evil.example"')
        ->and($html)->toContain('Gemaakt door')
        // Escaped, not promoted: the words survive and the tag stays text.
        ->and($html)->toContain('&lt;script&gt;');
});
