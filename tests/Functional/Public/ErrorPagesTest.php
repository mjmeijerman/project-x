<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
 * The two pages that are not a page.
 *
 * A visitor who mistypes an address, and an account that opens something it may not see,
 * both land on the instance's own shell with a way back - never on a bare framework page
 * that offers nothing to click.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptySharedSchema();
});

it('offers a way back from a page that does not exist', function (): void {
    $answer = $this->get('/deze-pagina-bestaat-niet');

    $answer->assertNotFound()
        ->assertSee(__('catalog.landing.page_missing.title'))
        ->assertSee(__('catalog.landing.page_missing.explain'))
        ->assertSee('href="'.route('home').'"', false)
        ->assertSee('href="'.route('login').'"', false);

    expect(substr_count((string) $answer->getContent(), '<h1'))->toBe(1)
        ->and((string) $answer->getContent())->not->toContain('catalog.landing.');
});

it('offers a way back from a page this account may not open', function (): void {
    // A route that only exists to reach the view: the panel and the learner shell both
    // answer 403 from middleware, and a middleware test would be about the middleware.
    Route::get('/__verboden', fn () => abort(403));

    $answer = $this->get('/__verboden');

    $answer->assertForbidden()
        ->assertSee(__('catalog.landing.page_forbidden.title'))
        ->assertSee(__('catalog.landing.page_forbidden.explain'))
        ->assertSee('href="'.route('home').'"', false);

    expect(substr_count((string) $answer->getContent(), '<h1'))->toBe(1);
});
