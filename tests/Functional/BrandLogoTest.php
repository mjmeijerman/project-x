<?php

declare(strict_types=1);

use App\Filament\Pages\AppearanceSettings;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Brand images through the application, not through a symlink.
 *
 * The defect: `Storage::url()` hands out /storage/brand/... paths, the public disk is not
 * linked into the web root on this deployment, and every one of those paths answered
 * 403. An uploaded logo appeared to save and never appeared - the operator's report was
 * "keeps showing the old logo", which sounds like caching and is not.
 *
 * The route is also where the cache headers live: a rendition is immutable, because its
 * name changes with its size and the file is rewritten under a new upload.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Storage::fake('public');
    Filament::setCurrentPanel('admin');
});

/**
 * A real PNG, so the response's content type is decided by bytes rather than by the name.
 */
function writeRendition(string $path): void
{
    // Any real PNG will do: the route decides the content type from the bytes.
    $image = imagecreatetruecolor(32, 8);

    expect($image)->not->toBeFalse();

    ob_start();
    imagepng($image);
    $bytes = (string) ob_get_clean();

    Storage::disk('public')->put($path, $bytes);
}

it('serves a rendition from the application, briefly cacheable and never as html', function (): void {
    writeRendition('brand/vakproef1/logo-128.png');

    $response = $this->get('/brand/vakproef1/logo-128.png');

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    // Deliberately *not* immutable: a new upload is written under the same name, so a
    // year-long cache would serve the old logo until the browser was emptied - which is
    // exactly the complaint this route exists to answer.
    $cache = (string) $response->headers->get('Cache-Control');

    expect($cache)->toContain('max-age=300')
        ->and($cache)->not->toContain('immutable')
        ->and($response->getContent())->toBe(Storage::disk('public')->get('brand/vakproef1/logo-128.png'));
});

it('answers 404 for a file that is not a rendition, and for one that does not exist', function (): void {
    writeRendition('brand/vakproef1/logo-128.png');
    Storage::disk('public')->put('brand/vakproef1/notes.txt', 'x');

    // The route names the shapes it serves: an arbitrary file under brand/ is not one.
    $this->get('/brand/vakproef1/notes.txt')->assertNotFound();
    $this->get('/brand/vakproef1/logo-512.png')->assertNotFound();
    $this->get('/brand/vakproef1/logo-64.png')->assertNotFound();
});

it('puts the square icon in the tab at three sizes, and the shipped icon when there is no logo', function (): void {
    $this->get('/')->assertOk()->assertSee('favicon.ico', false);

    Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.logo', UploadedFile::fake()->image('logo.png', 800, 600))
        ->call('save')
        ->assertHasNoFormErrors();

    $html = (string) $this->get('/')->assertOk()->getContent();

    // The tab and the home screen get the *square* renditions: a 4:1 wordmark squeezed
    // into a 4:1 slot next to the address bar is the defect this pins. The wide
    // rendition still serves the header, where the logo keeps its own shape.
    expect($html)->toContain('/brand/vakproef1/icon-32.png')
        ->and($html)->toContain('/brand/vakproef1/icon-96.png')
        ->and($html)->toContain('/brand/vakproef1/icon-180.png')
        ->and($html)->toContain('/brand/vakproef1/logo-128.png')
        ->and($html)->toContain('rel="apple-touch-icon"')
        ->and($html)->not->toContain('favicon.ico');
});
