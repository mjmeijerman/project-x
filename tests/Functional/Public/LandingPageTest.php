<?php

declare(strict_types=1);

use Vakproef\Catalog\Application\Command\AddLesson;
use Vakproef\Catalog\Application\Command\CreateCourse;
use Vakproef\Catalog\Application\Command\PublishCourse;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Theme\ThemeTokens;
use Vakproef\Shared\Infrastructure\Http\VisitorPreferences;

/*
 * The front door, from a visitor's seat.
 *
 * The page this replaces advertised a course and pointed at it; the link answered 302 to
 * /login, because a visitor has no seat. So the tests here are about what a stranger can
 * actually do: one action, in the header's own furniture, and no anchor that ends at a
 * sign-in wall.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptyEnrollmentSchema();
    emptyTraineeSchema();
    emptySharedSchema();
});

/**
 * One published course and one still in draft: the front door offers the first and not
 * the second, because "what we offer" and "what we are writing" are different questions.
 */
function landingCourses(): void
{
    $commands = app(CommandBus::class);

    $commands->dispatch(new CreateCourse(uuid(1), 'EHBO-2026', 'EHBO voor de praktijk', at('2026-01-01 09:00:00')));
    $commands->dispatch(new AddLesson(uuid(1), uuid(10), 'De hulpverleningsketen'));
    seedCourseContent(uuid(1)->toString());
    $commands->dispatch(new PublishCourse(uuid(1)));

    $commands->dispatch(new CreateCourse(uuid(2), 'BHV-2027', 'Nog in de maak', at('2026-01-02 09:00:00')));
}

it('greets a visitor with one promise, one action and one heading', function (): void {
    landingCourses();

    $response = $this->get('/');
    $html = (string) $response->getContent();

    $response->assertOk()
        ->assertSee(__('catalog.landing.promise'))
        ->assertSee(__('catalog.landing.lede'))
        ->assertSee(__('app.tagline'));

    // One h1, and it is the promise rather than the instance's name.
    expect(substr_count($html, '<h1'))->toBe(1)
        ->and(preg_match('/<h1[^>]*>\s*'.preg_quote(__('catalog.landing.promise'), '/').'\s*<\/h1>/', $html))->toBe(1);

    // Exactly one primary button, and it opens the invitation page - the door a visitor can
    // walk through without an account.
    expect(substr_count($html, 'button--primary'))->toBe(1)
        ->and(preg_match('/class="button button--primary"\s+href="'.preg_quote(route('trainee.invitation.request'), '/').'"/', $html))->toBe(1);

    // The sign-in form is the quiet second line, not a second door of the same weight.
    $response->assertSee('href="'.route('login').'"', false);
});

it('says how a visitor gets in, and never links at a wall', function (): void {
    landingCourses();

    $html = (string) $this->get('/')->getContent();

    preg_match_all('/<a\b[^>]*href="([^"]+)"/i', $html, $matches);
    $hrefs = array_values(array_unique($matches[1]));

    expect($hrefs)->not->toBeEmpty();

    foreach ($hrefs as $href) {
        if (str_starts_with($href, '#') || ! str_starts_with($href, 'http')) {
            continue;
        }

        // A link to another site is not a page this application answers, and the front
        // door carries exactly one: the builder's credit in the footer. Fetching it here
        // would make the suite depend on somebody else's server, so it is named instead -
        // a second external link fails as loudly as a wall does.
        if (parse_url($href, PHP_URL_HOST) !== parse_url((string) route('home'), PHP_URL_HOST)) {
            expect($href)->toBe('https://markmeijerman.nl');

            continue;
        }

        $answer = $this->get($href);

        expect($answer->status())->toBeLessThan(400, "The front door links to {$href}, which answers {$answer->status()} to a visitor.");

        if (! $answer->isRedirect()) {
            continue;
        }

        $location = (string) $answer->headers->get('Location');

        expect(parse_url($location, PHP_URL_PATH))->not->toBe('/login', "The front door links to {$href}, which sends a visitor to the sign-in form.");
    }
});

it('shows the courses that are published, without a link into any of them', function (): void {
    landingCourses();

    $response = $this->get('/');

    $response->assertOk()
        ->assertSee('EHBO voor de praktijk')
        ->assertDontSee('Nog in de maak')
        ->assertSee(__('catalog.landing.course_invite_only'))
        ->assertSee(__('catalog.landing.courses_note'));

    // A course page needs a seat: the card says how to get one instead of linking there.
    $response->assertDontSee('href="'.route('learner.courses.index').'"', false);
});

it('keeps the language and palette switches in the header', function (): void {
    $html = (string) $this->get('/')->getContent();

    $headerEnds = strpos($html, '</header>');
    $prefs = strpos($html, 'class="prefs');

    expect($headerEnds)->not->toBeFalse()
        ->and($prefs)->not->toBeFalse()
        ->and((int) $prefs)->toBeLessThan((int) $headerEnds)
        // One row of switches: a second copy in the footer would be two answers to one
        // question, and the e2e spec counts them.
        ->and(substr_count($html, 'class="prefs"'))->toBe(1);
});

it('prints every word it shows, and never a translation key', function (): void {
    // A dotted key inside a nested array does not resolve, and `__()` answers with the key
    // itself - so a page full of "catalog.landing.proof.lessons" is a page that renders
    // nothing while every assertion that compares a page to `__()` still passes.
    $html = (string) $this->get('/')->getContent();

    expect($html)->not->toContain('catalog.landing.')
        ->and($html)->not->toContain('certification.sample.')
        ->and($html)->not->toContain('trainee.invitation.request.')
        ->and($html)->not->toContain('app.steps.');
});

it('reads in both languages', function (): void {
    $this->get('/')->assertSee(__('catalog.landing.promise'));

    $this->withCookie(VisitorPreferences::LOCALE_COOKIE, 'en')
        ->get('/')
        ->assertSee(__('catalog.landing.promise', [], 'en'))
        ->assertSee(__('catalog.landing.lede', [], 'en'));
});

it('shows the certificate as this instance draws it, not as a picture of somebody else', function (): void {
    $tokens = ThemeTokens::fromArray(array_merge((array) config('theme'), [
        'brand' => 'Zorgacademie Achterhoek',
        'primary' => '#123456',
    ]));

    $this->app->instance(ThemeTokens::class, $tokens);
    $this->app->forgetInstance(CurrentAppearance::class);

    $response = $this->get('/');

    // The sample carries the instance's own name and its own brand colour, so a second
    // customer sees their certificate and not a screenshot of the demo's.
    $response->assertOk()
        ->assertSee('Zorgacademie Achterhoek')
        ->assertSee('--vakproef-primary: #123456', false)
        ->assertSee(__('certification.sample.title'))
        ->assertSee(__('certification.sample.number'))
        ->assertSee(__('certification.sample.note'));
});

it('sends a signed-in trainee to their own courses instead of the front door', function (): void {
    $trainee = aTrainee('anna@example.com', 'een-heel-lang-wachtwoord');

    $this->actingAs($trainee, 'trainee')
        ->get('/')
        ->assertRedirect(route('learner.courses.index'));
});
