<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Tests\TestCase;

/*
 * The favicon's own square cropper, pinned where a server test can see it.
 *
 * The defect: the favicon upload went straight to the field, and before that it opened the
 * logo's 4:1 frame. The operator's rule is one square, chosen before saving, with its own
 * previews - so what is asserted here is the wiring: each upload field has exactly one
 * cropper, the two frames disagree about their shape on purpose, and a vector is left
 * alone because the browser draws it at every size.
 *
 * What a test cannot see is the canvas a person drags; tests/e2e/design.spec.ts walks that,
 * from the file input to the saved 32, 96 and 180 square files.
 */

beforeEach(function (): void {
    emptySharedSchema();
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

/** The appearance page as the admin sees it. */
function faviconAppearanceHtml(TestCase $case): string
{
    return (string) $case->actingAs(anAdmin(), 'admin')->get('/admin/appearance')->assertOk()->getContent();
}

/** The markup of one cropper's script, so the ownership test cannot read the other's. */
function faviconCropperScriptOf(string $html, string $id): string
{
    $start = strpos($html, 'id="'.$id.'"');

    expect($start)->not->toBeFalse();

    $end = strpos($html, '</script>', (int) $start);

    expect($end)->not->toBeFalse();

    return substr($html, (int) $start, (int) $end - (int) $start);
}

it('gives the favicon its own square frame, next to the logo\'s wide one', function (): void {
    $html = faviconAppearanceHtml($this);

    // Two croppers, two shapes: the logo is 4:1 and the tab icon is 1:1. The shell draws
    // the frame from this ratio, so the numbers are the contract, not the comments.
    expect($html)->toContain('id="favicon-cropper"')
        ->toContain('id="logo-cropper"')
        ->toContain('data-crop-ratio="1"')
        ->toContain('data-crop-ratio="4"');

    // Its own copy, not the logo's sentences about a frame four times as wide as high.
    expect($html)->toContain(e(__('panel.favicon_cropper.title')))
        ->toContain(e(__('panel.favicon_cropper.use')))
        ->toContain(e(__('panel.favicon_cropper.previews')));

    // Four previews at the sizes a favicon is really met at, each drawn at its own size.
    foreach ([16, 32, 96, 180] as $size) {
        expect($html)->toContain('data-rendition="'.$size.'"')
            ->toContain('width="'.$size.'" height="'.$size.'"');
    }
});

it('lets each upload field have exactly one cropper, named by the field\'s own label', function (): void {
    $html = faviconAppearanceHtml($this);

    $favicon = faviconCropperScriptOf($html, 'favicon-cropper');
    $logo = faviconCropperScriptOf($html, 'logo-cropper');

    // The favicon cropper takes the square field and only the square field: a positive
    // test on the label association, never a position in the form.
    expect($favicon)->toContain("endsWith('icon-label')")
        ->not->toContain("endsWith('logo-label')");

    // And the logo cropper skips it, by the same test. Two croppers, two owners: a file
    // that reached both would be uploaded twice, at two shapes.
    expect($logo)->toContain("endsWith('icon-label')")
        ->toContain('input[aria-labelledby$="logo-label"]');
});

it('leaves a vector to the field, because a vector has no size to choose', function (): void {
    $favicon = faviconCropperScriptOf(faviconAppearanceHtml($this), 'favicon-cropper');

    // An SVG is drawn by the browser at every size; a crop here would bake one size in.
    expect($favicon)->toContain("file.type === 'image/svg+xml'")
        // A file the browser cannot decode closes the dialog and leaves the field alone.
        ->toContain('loaded.onerror = close');
});

it('keeps the field usable without javascript, and says what will happen then', function (): void {
    $html = faviconAppearanceHtml($this);

    // No script, no cropper: the field still uploads, and the server contains a
    // non-square file on the brand colour - which the help text now names as the fallback.
    expect($html)->toContain(e(__('panel.brand.favicon_help')))
        // The stored icon can be re-shaped without uploading it again.
        ->toContain('data-favicon-cropper-current');
});
