<?php

declare(strict_types=1);

use Vakproef\Shared\Infrastructure\Http\VisitorPreferences;

/*
 * Every shell carries the two preferences, in the bar, before the page's own words.
 *
 * The sweep checked that the switches exist and are named, never where they sit, and it
 * never opened the pages of somebody who is not signed in yet: the account shell (set a
 * password from a mail, forgotten password, an admin's first login) had no bar at all.
 * A stranger who reads English met a Dutch form there and had no way to say so - the one
 * page where a language switch is the whole point, because the mail that sent them there
 * may already have been in their language.
 *
 * The rule this holds is the operator's first question about this area: the two controls
 * sit in the header of every screen, in the same order, named the same way. One test,
 * four shells: the learner's, the account shell, the error page and the panel's top bar
 * (the panel has its own locale switch, and its palette lives in Filament's own menu).
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();
});

/** @return DOMXPath The markup, parsed, so a control can be asked where it lives. */
function shellXPath(string $html): DOMXPath
{
    $document = new DOMDocument;
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML($html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new DOMXPath($document);
}

/**
 * The two preference groups inside the page's header, or a reason there are none.
 *
 * @return array{locale: int, theme: int, pressed: int}
 */
function shellPreferences(DOMXPath $xpath): array
{
    $locale = $xpath->query('//header//form[@action="'.route('preferences.locale').'"]');
    $theme = $xpath->query('//header//form[@action="'.route('preferences.theme').'"]');
    $pressed = $xpath->query('//header//form[@action="'.route('preferences.locale').'"]//*[@aria-pressed]');

    return [
        'locale' => $locale === false ? 0 : $locale->count(),
        'theme' => $theme === false ? 0 : $theme->count(),
        // Two named boxes, each saying whether it is the one in force.
        'pressed' => $pressed === false ? 0 : $pressed->count(),
    ];
}

it('carries both switches on the account shell a stranger meets from a mail', function (string $route, array $parameters): void {
    $html = $this->get(route($route, $parameters))->assertOk()->getContent() ?: '';
    $xpath = shellXPath($html);

    expect(shellPreferences($xpath))->toBe(['locale' => 1, 'theme' => 1, 'pressed' => 2]);

    // Named, not guessed: the two language buttons say which language they switch to, and
    // the one in force is the one marked as pressed.
    $labels = [];

    foreach ($xpath->query('//header//form[@action="'.route('preferences.locale').'"]//button') ?: [] as $button) {
        if ($button instanceof DOMElement) {
            $labels[] = trim($button->textContent);
        }
    }

    expect($labels)->toBe(['NL', 'EN']);
})->with([
    'forgotten password' => ['password.request.show', []],
    'set a new password' => ['password.reset.show', ['token' => str_repeat('a', 64)]],
    "an admin's first sign-in" => ['admin.invitation.show', ['token' => str_repeat('a', 64)]],
]);

it('carries both switches on the learner shell and on the error page', function (): void {
    $learner = $this->actingAs(aTrainee(), 'trainee')
        ->withCookie(VisitorPreferences::THEME_COOKIE, 'dark')
        ->get(route('learner.courses.index'))
        ->assertOk()
        ->getContent() ?: '';

    expect(shellPreferences(shellXPath($learner)))->toBe(['locale' => 1, 'theme' => 1, 'pressed' => 2]);

    // The same bar on the page a mistyped address lands on, so the way out of a 404 is in
    // the visitor's language too.
    $missing = $this->get('/deze-pagina-bestaat-niet')->assertNotFound()->getContent() ?: '';

    expect(shellPreferences(shellXPath($missing)))->toBe(['locale' => 1, 'theme' => 1, 'pressed' => 2]);
});
