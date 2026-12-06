<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Vakproef\Shared\Infrastructure\Theme\FaviconRenditions;
use Vakproef\Shared\Infrastructure\Theme\InvalidFavicon;
use Vakproef\Shared\Infrastructure\Theme\Raster;

/*
 * PW-16: the icon's size ceiling belongs to the server, not to the file picker.
 *
 * The report measured a 696 kB PNG reaching the store because the limit lived only in
 * FilePond, so a request that skips the browser posted straight past it. The ceiling has
 * since moved (pr-favicon-size: an *input* ceiling of 12 MB, because a phone photograph
 * is what an admin has, and what is stored is a 180 px rendition), and this file pins the
 * half that matters here: a request that never touches FilePond, the field or Livewire is
 * still refused by the pipeline itself - in the admin's language, with the number in it.
 *
 * The 696 kB file is not the case any more, and deliberately so: it is under the ceiling
 * the product now promises, and it is shrunk rather than refused.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Storage::fake('public');
});

/**
 * A PNG of random 4x4 blocks: the pixels do not compress, so the byte count follows the
 * size asked for. A smooth picture would come out at a few kilobytes.
 */
function noisyPng(int $side, int $block = 4): string
{
    $size = max(1, $side);
    $image = imagecreatetruecolor($size, $size);

    if ($image === false) {
        throw new RuntimeException('Cannot allocate the image.');
    }

    for ($y = 0; $y < $side; $y += $block) {
        for ($x = 0; $x < $side; $x += $block) {
            $colour = (random_int(0, 255) << 16) | (random_int(0, 255) << 8) | random_int(0, 255);

            imagefilledrectangle($image, $x, $y, min($x + $block - 1, $side - 1), min($y + $block - 1, $side - 1), $colour);
        }
    }

    ob_start();
    imagepng($image, null, 0);

    return (string) ob_get_clean();
}

/**
 * Stages a file on the private disk as the panel's upload does, and returns its path.
 */
function stageCeilingUpload(string $name, string $contents): string
{
    Storage::disk('local')->put('appearance-uploads/'.$name, $contents);

    return 'appearance-uploads/'.$name;
}

it('refuses a raster above the ceiling straight into the pipeline, in both languages', function (): void {
    // Above 12 MB, and a real PNG header with the bytes padded past the ceiling: the size
    // is decided before anything is decoded, which is the point - no field, no cropper, no
    // FilePond, exactly the request a browser that ignores the client-side limit sends.
    $upload = stageCeilingUpload('bomb.png', noisyPng(64).str_repeat("\0", Raster::MAX_UPLOAD_BYTES));

    expect(Storage::disk('local')->size($upload))->toBeGreaterThan(Raster::MAX_UPLOAD_BYTES);

    $sentences = [];

    foreach (['nl', 'en'] as $locale) {
        app()->setLocale($locale);

        $refused = null;

        try {
            app(FaviconRenditions::class)->store($upload, 'vakproef1');
        } catch (InvalidFavicon $error) {
            $refused = $error;
        }

        expect($refused)->not->toBeNull()
            // A size sentence, not a format one: the file is a picture and the fix is
            // another picture.
            ->and($refused?->sentence())->toBe(__('panel.brand.favicon_too_large', locale: $locale))
            ->and($refused?->sentence())->toContain('12 MB');

        $sentences[$locale] = $refused?->sentence();
    }

    expect($sentences['nl'])->not->toBe($sentences['en'])
        ->and($sentences['nl'])->toContain('12 MB')
        ->and($sentences['en'])->toContain('12 MB')
        ->and(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe([]);
});

it('refuses an SVG above its own ceiling, and keeps the two sentences apart', function (): void {
    $refused = null;

    try {
        app(FaviconRenditions::class)->store(
            stageCeilingUpload('huge.svg', str_pad('<svg xmlns="http://www.w3.org/2000/svg"></svg>', Raster::MAX_SVG_BYTES + 1, ' ')),
            'vakproef1',
        );
    } catch (InvalidFavicon $error) {
        $refused = $error;
    }

    expect($refused?->sentence())->toBe(__('panel.brand.favicon_svg_too_large'))
        // "Shrink the photo" and "the SVG is not a photo" are two different answers; one
        // sentence for both would send a person to the wrong fix.
        ->and($refused?->sentence())->not->toBe(__('panel.brand.favicon_too_large'))
        ->and(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe([]);
});

it('accepts a photograph of the size the report measured, because it is under the ceiling', function (): void {
    // The size class the finding names (696 kB). Under the input ceiling the answer is a
    // stored rendition, not a refusal: making the operator shrink it was the defect that
    // pr-favicon-size removed, and a 512 kB refusal here would bring it back.
    $png = noisyPng(512);

    expect(strlen($png))->toBeGreaterThan(512 * 1024);

    $stored = app(FaviconRenditions::class)->store(stageCeilingUpload('phone.png', $png), 'vakproef1');

    expect($stored)->toBe('brand/vakproef1/favicon-180.png')
        ->and(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe([
            'brand/vakproef1/favicon-180.png',
            'brand/vakproef1/favicon-32.png',
            'brand/vakproef1/favicon-96.png',
        ])
        ->and(Storage::disk('public')->size($stored))->toBeLessThan(512 * 1024);
});
