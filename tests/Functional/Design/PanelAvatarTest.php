<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/*
 * The panel's avatar is drawn here, not fetched from a third party.
 *
 * Filament ships a provider that returns a ui-avatars.com URL, and the panel's own Content
 * Security Policy refuses every image that is not this instance's or a data URI - so the
 * user menu showed a broken image on every page, while asking a stranger's server who had
 * just signed in. A browser cannot be the fence for this (the request is the defect even
 * when the image loads), so the markup is.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Storage::fake('public');
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

/**
 * The data URI of the avatar the panel rendered, decoded.
 */
function renderedAvatar(string $html): string
{
    $marker = 'data:image/svg+xml;base64,';
    $start = strpos($html, $marker);
    $end = $start === false ? false : strpos($html, '"', $start + strlen($marker));

    if ($start === false || $end === false) {
        throw new RuntimeException('the user menu rendered no inline avatar');
    }

    return (string) base64_decode(substr($html, $start + strlen($marker), $end - $start - strlen($marker)), true);
}

it('draws the avatar instead of asking a third party for it', function (): void {
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()->getContent();

    expect($html)->not->toContain('ui-avatars.com');

    $svg = renderedAvatar($html);

    // The only URL left is the namespace declaration; nothing in the picture fetches
    // anything, so a page cannot be asked to load a stranger's image again.
    expect($svg)->not->toContain('https://')
        ->and($svg)->not->toContain('href=')
        ->and($svg)->toContain('<svg')
        ->and($svg)->toContain('<text');
});

it('puts the account’s initials on the instance’s own brand colour', function (): void {
    $theme = ThemeTokens::fromArray((array) config('theme'));

    app()->instance(ThemeTokens::class, $theme);
    app()->forgetInstance(CurrentAppearance::class);

    $svg = renderedAvatar((string) $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()->getContent());

    // "Beheer" is one word, so one letter; the colour is the brand's, not a literal.
    expect($svg)->toContain('>B</text>')
        ->and($svg)->toContain($theme->brandColour('primary', $theme->paletteMode()));
});
