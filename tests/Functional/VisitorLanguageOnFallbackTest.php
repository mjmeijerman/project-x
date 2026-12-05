<?php

declare(strict_types=1);

use Vakproef\Shared\Infrastructure\Http\VisitorPreferences;

/*
 * The one page that belongs to no route, in the visitor's own language.
 *
 * An address that matches nothing is answered by the framework outside every route group,
 * so the middleware that carries the visitor's own language never ran there: an English
 * visitor who mistyped a link got the instance's default language, `html lang="nl"` and all,
 * while a route that exists and refuses (`/uitnodiging/<bogus>`) answered English. Both
 * directions are pinned here, because a fix that reads the cookie on the fallback only
 * proves half of it - the instance's own default has to lose to the visitor either way.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptySharedSchema();
});

it('answers an address that matches no route in the visitor’s own language', function (): void {
    $answer = $this->withCookie(VisitorPreferences::LOCALE_COOKIE, 'en')->get('/bestaat-niet');

    $answer->assertNotFound();

    $html = (string) $answer->getContent();

    expect($html)->toContain('<html lang="en"')
        ->and($html)->toContain(__('catalog.landing.page_missing.title', locale: 'en'))
        ->and($html)->toContain(__('catalog.landing.page_missing.explain', locale: 'en'))
        ->and($html)->not->toContain(__('catalog.landing.page_missing.title', locale: 'nl'));
});

it('answers it in the visitor’s own language on an instance whose default is the other one', function (): void {
    app()->setLocale('en');

    $answer = $this->withCookie(VisitorPreferences::LOCALE_COOKIE, 'nl')->get('/bestaat-niet');

    $answer->assertNotFound();

    $html = (string) $answer->getContent();

    expect($html)->toContain('<html lang="nl"')
        ->and($html)->toContain(__('catalog.landing.page_missing.title', locale: 'nl'))
        ->and($html)->not->toContain(__('catalog.landing.page_missing.title', locale: 'en'));
});
