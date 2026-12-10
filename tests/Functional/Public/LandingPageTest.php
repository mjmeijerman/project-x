<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;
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
        // a second external link fails as loudly as a wall does. A `mailto:` is not a page
        // either and never reaches this branch: the address is not a url this application
        // answers, and a visitor's browser opens their own mail client with it.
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

it('meets a stranger with the demo band under the hero, and says it once', function (): void {
    landingCourses();

    $response = $this->get('/');
    $html = (string) $response->getContent();

    // The band's four things: the label, the heading, the operator's sentence, and the
    // address as a button rather than as an underlined word in the sentence.
    $response->assertOk()
        ->assertSee('class="landing-demo-label"', false)
        ->assertSee(__('catalog.landing.demo.label'))
        ->assertSee(__('catalog.landing.demo.heading'))
        ->assertSee(__('catalog.landing.demo.body'))
        ->assertSee(__('catalog.landing.demo.action'))
        // The action is the address: one href, spelled out, carrying exactly this mailbox.
        ->assertSee('href="mailto:vakproef@markmeijerman.nl"', false)
        ->assertSee('>'.__('catalog.landing.demo.action').'</a>', false);

    $band = strpos($html, 'class="landing-demo"');
    $hero = strpos($html, 'class="landing-hero"');
    $proof = strpos($html, '<h2>'.__('catalog.landing.proof_title').'</h2>');
    $footer = strpos($html, '<footer class="shell-footer">');

    expect($band)->not->toBeFalse()
        ->and($hero)->not->toBeFalse()
        ->and($proof)->not->toBeFalse()
        ->and($footer)->not->toBeFalse()
        // Directly under the hero, and above the footer by a wide margin: a stranger meets
        // the invitation before the proof, the sample certificate, the steps and the
        // course list.
        ->and((int) $band)->toBeGreaterThan((int) $hero)
        ->and((int) $band)->toBeLessThan((int) $proof)
        ->and((int) $band)->toBeLessThan((int) $footer)
        // Said once: the aside it replaces is gone, so the page carries one address and
        // no second, quieter copy of the same invitation.
        ->and(substr_count($html, 'mailto:vakproef@markmeijerman.nl'))->toBe(1)
        ->and($html)->not->toContain('landing-business')
        // No second primary action: the band invites with the quiet button, and the hero's
        // invitation stays the only filled one on the page.
        ->and(substr_count($html, 'button--primary'))->toBe(1);
});

it('reads the demo band in both languages, from one address', function (): void {
    // The address is one value and the words around it are another, and neither is written
    // in a view: a demo address typed into a Blade file is an address an instance cannot
    // change and a translator cannot see.
    expect(__('catalog.landing.demo.email', [], 'nl'))->toBe('vakproef@markmeijerman.nl')
        ->and(__('catalog.landing.demo.email', [], 'en'))->toBe('vakproef@markmeijerman.nl');

    foreach (['nl', 'en'] as $locale) {
        $demo = (array) trans('catalog.landing.demo', [], $locale);

        $html = (string) $this->withCookie(VisitorPreferences::LOCALE_COOKIE, $locale)->get('/')->getContent();

        expect($html)->toContain(e($demo['label']))
            ->and($html)->toContain(e($demo['heading']))
            ->and($html)->toContain(e($demo['body']))
            ->and($html)->toContain('href="mailto:vakproef@markmeijerman.nl"')
            ->and($html)->toContain('>'.e($demo['action']).'</a>');
    }

    // Two locales, two sentences: a page that prints the Dutch band in English is exactly
    // what a translation nobody reads looks like.
    expect(__('catalog.landing.demo.heading', [], 'en'))->not->toBe(__('catalog.landing.demo.heading', [], 'nl'))
        ->and(__('catalog.landing.demo.body', [], 'en'))->not->toBe(__('catalog.landing.demo.body', [], 'nl'))
        ->and(__('catalog.landing.demo.action', [], 'en'))->not->toBe(__('catalog.landing.demo.action', [], 'nl'));

    $offenders = [];

    foreach (Finder::create()->files()->in(resource_path('views'))->name('*.blade.php') as $view) {
        if (str_contains((string) file_get_contents($view->getPathname()), 'vakproef@markmeijerman.nl')) {
            $offenders[] = $view->getRelativePathname();
        }
    }

    expect($offenders)->toBe([]);
});

it('shows the demo band on the front door and on no learner page', function (): void {
    // The band is the front door's, and it belongs to a stranger: a trainee reading their
    // own courses is past the invitation, and a second copy there would be an advert in
    // somebody's workspace.
    $this->get('/')->assertOk()->assertSee(__('catalog.landing.demo.heading'));

    $this->actingAs(aTrainee(), 'trainee')
        ->get(route('learner.courses.index'))
        ->assertOk()
        ->assertDontSee('<section class="landing-demo"', false)
        ->assertDontSee(__('catalog.landing.demo.heading'))
        ->assertDontSee('mailto:vakproef@markmeijerman.nl', false);
});
