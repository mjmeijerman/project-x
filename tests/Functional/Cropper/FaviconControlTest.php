<?php

declare(strict_types=1);

use Filament\Facades\Filament;

/*
 * The favicon is one square in its own control, and the logo cropper's two bottom
 * buttons say what they do - pinned in the markup, because a canvas is not something a
 * server test can look at.
 *
 * The defects: the favicon upload opened the logo's 4:1 cropper and showed the logo's
 * renditions, tab icon included; and the cropper's cancel/use buttons were filled in by
 * javascript, so a script that failed or had not run yet left two blank buttons.
 *
 * What is asserted is the shape the browser builds from: a frame that is 1:1 by rule, a
 * preview for each of 16, 32, 96 and 180 pixels drawn at exactly that many CSS pixels, no
 * favicon rendition in the logo strip, and every label present before any script runs.
 */

beforeEach(function (): void {
    emptySharedSchema();
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

it('shows the tab icon as one square at four real sizes, and keeps it out of the logo strip', function (): void {
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin/appearance')->assertOk()->getContent();

    // The frame: square by rule, so a non-square file cannot make it a rectangle.
    expect($html)->toContain('id="favicon-control"')
        ->toContain('data-favicon-frame')
        ->toContain('aspect-ratio: 1 / 1')
        ->toContain('object-fit: contain');

    // Four previews, each at its own pixel size - the tab at 1x and 2x, the bookmark tile
    // and the phone's home screen. The 16 is the 32 the server writes, downscaled by the
    // browser, which is what a classic tab does with it.
    foreach ([16, 32, 96, 180] as $size) {
        expect($html)->toContain('data-favicon-preview="'.$size.'"')
            ->toContain('style="width: '.$size.'px; height: '.$size.'px;"');
    }

    // The logo strip no longer previews a tab icon it does not produce.
    expect($html)->not->toContain('data-rendition="favicon"')
        ->not->toContain(e(__('panel.cropper.rendition_favicon')));

    // And the favicon's own control is on the page, with copy of its own.
    expect($html)->toContain(e(__('favicon.frame_caption')));
});

it('names the cropper\'s two bottom buttons in the markup, in both languages', function (): void {
    // One admin for both locales: the account is a fixture of the test, not of the loop.
    $admin = anAdmin();

    foreach (['nl', 'en'] as $locale) {
        app()->setLocale($locale);

        $html = (string) $this->actingAs($admin, 'admin')->get('/admin/appearance')->assertOk()->getContent();

        expect($html)->toContain('class="cropper-cancel">'.e(__('panel.cropper.cancel', [], $locale)).'</button>')
            ->toContain('class="cropper-use">'.e(__('panel.cropper.use', [], $locale)).'</button>')
            // No empty interactive element left for a script to fill: the help, the hint
            // and the out-zoom sentence are copy, and copy is rendered here.
            ->not->toMatch('/<button[^>]*class="cropper-(cancel|use)"[^>]*>\s*<\/button>/')
            ->toContain('class="cropper-help">'.e(__('panel.cropper.help', [], $locale)))
            ->toContain('class="cropper-hint">'.e(__('panel.cropper.nudge', [], $locale)))
            ->toContain('class="cropper-out-zoom">'.e(__('panel.cropper.out_zoom', [], $locale)))
            // Focusable without a script telling it so: a real button in the tab order.
            ->toContain('<button type="button" class="cropper-cancel">')
            ->toContain('<button type="button" class="cropper-use">');
    }
});
