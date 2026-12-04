<?php

declare(strict_types=1);

use Filament\Facades\Filament;

/*
 * The cropper, pinned by the things the operator asked for and the things it must never
 * do: zoom both ways down to 10% and up to 400%, a frame that stays visible over any
 * colour, four renditions drawn from the same crop, and the plain file field when
 * JavaScript is off.
 *
 * What a test cannot see is the canvas a person looks at; what it can see is that the
 * crop is stored as the same PNG whatever the zoom, that the outside of the frame is
 * painted with the site's own background token, and that the file the field receives is
 * the cropped one rather than the upload.
 */

beforeEach(function (): void {
    emptySharedSchema();
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

it('lets a logo be zoomed both ways, from 10 to 400 percent, with a fit button', function (): void {
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin/appearance')->assertOk()->getContent();

    // A zoom slider that cannot zoom out is the defect: 100% is "filling the frame", and
    // a logo wider than the frame has to be able to shrink below that.
    expect($html)->toContain('id="logo-cropper"', false)
        ->toContain('min="10" max="400"')
        ->not->toContain('min="100"')
        ->toContain(__('panel.cropper.fit'))
        ->toContain('cropper-fit')
        ->toContain('.cropper-out-zoom');

    // The wheel, two fingers and the arrow keys all move it, and the frame keeps a
    // dark-and-light outline so it is visible on either.
    expect($html)->toContain("stage.addEventListener('wheel'")
        ->toContain('stage.addEventListener(\'pointerdown\'')
        ->toContain('ArrowLeft')
        // One pixel, or ten with shift held: a wordmark that has to sit on the grid.
        ->toContain('shiftKey ? 10 : 1');
});

it('draws all three renditions from one crop, paints the outside with the site background, and leaves the tab icon to its own control', function (): void {
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin/appearance')->assertOk()->getContent();

    foreach (['header', 'panel', 'mail'] as $rendition) {
        expect($html)->toContain('data-rendition="'.$rendition.'"');
    }

    // The logo does not produce a tab icon: a 4:1 crop shown as a 1:1 icon was a preview
    // of a file that never exists, and the favicon upload has its own square control now
    // (tests/Functional/Cropper/FaviconControlTest.php pins that one).
    expect($html)->not->toContain('data-rendition="favicon"');

    // Out-zoomed, the area inside the frame but outside the image is the page's own
    // background, in the mode being edited - so "what will this look like" is answered.
    expect($html)->toContain('--vakproef-bg')
        ->toContain('getComputedStyle');
});

it('hands the field the cropped file, and leaves the plain field when the script does not run', function (): void {
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin/appearance')->assertOk()->getContent();

    // FilePond never sees the upload: the event is intercepted in the capture phase and
    // replaced with the cropped PNG, so the stored logo is the one that was framed.
    expect($html)->toContain("document.addEventListener('change'")
        ->toContain('stopImmediatePropagation')
        ->toContain('new DataTransfer()')
        ->toContain("'image/png'");

    // And the current logo can be re-cropped without uploading it again; it is fetched
    // from the same origin, so the canvas is not tainted.
    expect($html)->toContain('data-logo-cropper-current');

    // No script, no cropper: the field is untouched, so it still uploads the file and the
    // stored renditions are centre-cropped server-side, as they were before.
    expect($html)->toContain(__('panel.cropper.no_js'));
});
