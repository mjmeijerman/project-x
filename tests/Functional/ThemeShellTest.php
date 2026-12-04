<?php

declare(strict_types=1);

use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/*
 * The theme reaches the page as CSS custom properties and as nothing else: one
 * :root block per page, values from the validated token set, and no token ever
 * rendered as markup.
 */

it('renders the configured tokens into :root', function (): void {
    // The page prefers a stored appearance over the configured one, and the Functional
    // suite writes appearances in other tests: emptying the shared schema is what makes
    // this test about the configured tokens, whoever ran before it.
    emptySharedSchema();

    $this->get('/')
        ->assertOk()
        ->assertSee('--vakproef-primary: '.config('theme.primary'), false)
        ->assertSee('--vakproef-font-stack:', false)
        ->assertSee('--vakproef-radius:', false);
});

it('renders a different primary colour when the deployment asks for one', function (): void {
    // The theme is resolved per request (ShareAppearance), so a deployment that changes
    // THEME_PRIMARY changes what the page says without any other code changing.
    emptySharedSchema();

    $tokens = ThemeTokens::fromArray(array_merge((array) config('theme'), ['primary' => '#123456']));

    $this->app->instance(ThemeTokens::class, $tokens);
    $this->app->forgetInstance(CurrentAppearance::class);

    $this->get('/')
        ->assertOk()
        ->assertSee('--vakproef-primary: #123456', false);
});

it('escapes a token instead of rendering it as markup', function (): void {
    emptySharedSchema();

    $tokens = ThemeTokens::fromArray(array_merge((array) config('theme'), ['brand' => '<script>alert(1)</script>']));

    $this->app->instance(ThemeTokens::class, $tokens);
    $this->app->forgetInstance(CurrentAppearance::class);

    $this->get('/')
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false);
});
