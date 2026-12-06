<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Vakproef\Shared\Infrastructure\Theme\FaviconRenditions;
use Vakproef\Shared\Infrastructure\Theme\InvalidFavicon;
use Vakproef\Shared\Infrastructure\Theme\InvalidLogo;
use Vakproef\Shared\Infrastructure\Theme\LogoRenditions;
use Vakproef\Shared\Infrastructure\Theme\Raster;

/*
 * What actually gets stored, from the file people actually have.
 *
 * The report that started this: "ik krijg nu een error bij favicon dat het bestand te
 * groot is. bijsnijden is backend werk of frontend werk maakt niet uit, maar niet werk
 * van de gebruiker." A normal phone photograph is 2-8 MB, so the proof has to be a file
 * that size going in and a small, square, EXIF-free file coming out - and it has to be
 * measured in pixels and bytes, because "the pipeline handles it" is not something a
 * reader can check.
 *
 * The photo is synthetic on purpose: 4x4 blocks of random colour plus a red square in
 * the middle. The blocks make it a real 5 MB JPEG (a solid colour compresses to twenty
 * kilobytes however many pixels it has) and the red square is the structure the
 * downscale has to keep, so the stored rendition can be checked at a pixel and not only
 * at its size.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Storage::fake('public');
});

/**
 * A 4032 x 3024 JPEG of about 5.6 MB, with a red square in the middle and an EXIF block
 * a camera would have written.
 *
 * Quality 82 is what lands just above 5 MB: at 90 the same picture is 8 MB and the test
 * would spend a second per run compressing detail it never asserts on.
 */
function phonePhoto(): string
{
    $width = 4032;
    $height = 3024;
    $block = 4;

    $image = imagecreatetruecolor($width, $height);

    if ($image === false) {
        throw new RuntimeException('Cannot allocate the photo.');
    }

    for ($y = 0; $y < $height; $y += $block) {
        for ($x = 0; $x < $width; $x += $block) {
            $colour = (random_int(0, 255) << 16) | (random_int(0, 255) << 8) | random_int(0, 255);

            imagefilledrectangle($image, $x, $y, min($x + $block - 1, $width - 1), min($y + $block - 1, $height - 1), $colour);
        }
    }

    $red = (int) imagecolorallocate($image, 255, 0, 0);

    imagefilledrectangle($image, 1416, 912, 2616, 2112, $red);

    ob_start();
    imagejpeg($image, null, 82);
    $jpeg = (string) ob_get_clean();

    // The camera's own metadata, as a real APP1 segment behind the SOI marker. Written
    // here and not by GD, because the assertion is that the pipeline drops it: a test
    // whose source never carried EXIF proves nothing about the file it stores.
    $payload = "GPS 52.09 6.11 - camera owner: mjmeijerman\n";
    $segment = "\xFF\xE1".pack('n', 2 + strlen($payload))."Exif\0\0".$payload;

    return substr($jpeg, 0, 2).$segment.substr($jpeg, 2);
}

/**
 * Stages a file on the private disk the way the panel's upload does.
 */
function stageBrandUpload(string $name, string $contents): string
{
    Storage::disk('local')->put('appearance-uploads/'.$name, $contents);

    return 'appearance-uploads/'.$name;
}

/** @return array{0: int, 1: int} */
function brandImageSize(string $path): array
{
    $size = getimagesize(Storage::disk('public')->path($path));

    if ($size === false) {
        throw new RuntimeException('Not an image: '.$path);
    }

    return [$size[0], $size[1]];
}

it('turns a 5 MB, 4032 x 3024 phone photo into a 180 px favicon under 200 kB with no EXIF', function (): void {
    $photo = phonePhoto();

    expect(strlen($photo))->toBeGreaterThanOrEqual(5_000_000)
        ->and(strlen($photo))->toBeLessThan(Raster::MAX_UPLOAD_BYTES)
        ->and($photo)->toContain("Exif\0\0");

    $stored = app(FaviconRenditions::class)->store(
        stageBrandUpload('photo.jpg', $photo),
        'vakproef1',
        '#123456',
    );

    expect($stored)->toBe('brand/vakproef1/favicon-180.png');

    // Every rendition is the square the page links, and the largest one is 180 x 180 -
    // from a 4:3 source, so a pipeline that merely passed the file through would fail
    // here rather than in the browser.
    foreach ([32 => 32, 96 => 96, 180 => 180] as $size => $expected) {
        [$width, $height] = brandImageSize('brand/vakproef1/favicon-'.$size.'.png');

        expect($width)->toBe($expected)->and($height)->toBe($expected);
    }

    $bytes = (string) Storage::disk('public')->get($stored);

    expect(strlen($bytes))->toBeLessThan(200 * 1024)
        // The camera's metadata is gone: the file is re-encoded from decoded pixels.
        ->and($bytes)->not->toContain("Exif\0\0")
        ->and($bytes)->not->toContain('mjmeijerman');

    // And the picture is still a picture: the red square is at the centre, on the brand
    // colour the caller gave, not a grey mush and not a stretched 4:3 band.
    $image = imagecreatefromstring($bytes);

    if ($image === false) {
        throw new RuntimeException('The stored favicon does not decode.');
    }

    $middle = (int) imagecolorat($image, 90, 90);
    $corner = (int) imagecolorat($image, 0, 0);

    expect(($middle >> 16) & 0xFF)->toBeGreaterThan(200)
        ->and(($middle >> 8) & 0xFF)->toBeLessThan(60)
        ->and($middle & 0xFF)->toBeLessThan(60)
        ->and($corner)->toBe((0x12 << 16) | (0x34 << 8) | 0x56);
});

it('downscales the same photo through the logo pipeline to at most 1200 px wide, under 600 kB', function (): void {
    $photo = phonePhoto();

    $stored = app(LogoRenditions::class)->store(
        stageBrandUpload('photo-logo.jpg', $photo),
        'vakproef1',
        '#123456',
    );

    expect($stored)->toBe('brand/vakproef1/logo-128.jpg');

    $widest = 0;
    $largest = 0;

    foreach (Storage::disk('public')->allFiles('brand/vakproef1') as $path) {
        [$width] = brandImageSize($path);

        $widest = max($widest, $width);
        $largest = max($largest, Storage::disk('public')->size($path));

        expect((string) Storage::disk('public')->get($path))->not->toContain("Exif\0\0");
    }

    // 1200 px is the widest the appearance page promises, 600 kB the largest file: the
    // photo is 4032 px and 5 MB, and neither of those numbers reaches the public disk.
    expect($widest)->toBeLessThanOrEqual(1200)
        ->and($largest)->toBeLessThan(600 * 1024);
});

it('refuses a ZIP that is named .png with the format sentence, and stores nothing', function (): void {
    $zip = "PK\x03\x04".str_repeat('x', 2048);

    $refused = null;

    try {
        app(FaviconRenditions::class)->store(stageBrandUpload('not-an-image.png', $zip), 'vakproef1');
    } catch (InvalidFavicon $error) {
        $refused = $error;
    }

    expect($refused)->not->toBeNull()
        // A sentence about the format, not about the size: telling someone their 2 kB
        // file is too large would send them shrinking a file that is already tiny.
        ->and($refused?->sentence())->toBe(__('panel.brand.favicon_type'))
        ->and(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe([]);
});

it('passes an SVG through untouched, byte for byte', function (): void {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" fill="#0a7c4a"/></svg>';

    $stored = app(FaviconRenditions::class)->store(stageBrandUpload('mark.svg', $svg), 'vakproef1');

    expect($stored)->toBe('brand/vakproef1/favicon.svg')
        ->and(Storage::disk('public')->get($stored))->toBe($svg)
        // Rasterising it would need a renderer this image does not carry, and would bake
        // one size into a document the browser draws at every size.
        ->and(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe(['brand/vakproef1/favicon.svg']);
});

it('refuses an SVG above its own 1 MB ceiling, and a raster above the 12 MB one', function (): void {
    $hugeSvg = str_pad('<svg xmlns="http://www.w3.org/2000/svg"></svg>', Raster::MAX_SVG_BYTES + 1, ' ');

    $svgRefused = null;

    try {
        app(FaviconRenditions::class)->store(stageBrandUpload('huge.svg', $hugeSvg), 'vakproef1');
    } catch (InvalidFavicon $error) {
        $svgRefused = $error;
    }

    expect($svgRefused?->sentence())->toBe(__('panel.brand.favicon_svg_too_large'))
        ->and($svgRefused?->sentence())->toContain('1 MB');

    $logoRefused = null;

    try {
        app(LogoRenditions::class)->store(
            stageBrandUpload('huge.jpg', str_repeat('x', Raster::MAX_UPLOAD_BYTES + 1)),
            'vakproef1',
        );
    } catch (InvalidLogo $error) {
        $logoRefused = $error;
    }

    // The ceiling is named in megabytes, because that is the unit a file manager shows
    // the person who has to pick another file.
    expect($logoRefused?->sentence())->toBe(__('panel.brand.logo_too_large'))
        ->and($logoRefused?->sentence())->toContain('12 MB')
        ->and(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe([]);
});

it('keeps one place where a raster is scaled and encoded', function (): void {
    // The logo and the favicon are two fields and one pipeline. A second copy of "scale it,
    // keep the ratio, re-encode it" is how one of them loses the EXIF strip or starts
    // upscaling a small image, and no pixel assertion would say so until it did.
    $theme = base_path('src/Shared/Infrastructure/Theme');
    $owners = [];

    foreach (glob($theme.'/*.php') ?: [] as $file) {
        $source = (string) file_get_contents($file);

        if (preg_match('/\b(imagepng|imagejpeg|imagewebp|imagecopyresampled|imagecopyresized)\s*\(/', $source) === 1) {
            $owners[] = basename($file);
        }
    }

    expect($owners)->toBe(['Raster.php']);
});

it('stores a png logo the serving route will still hand out', function (): void {
    // The source extension is kept, so a photographic PNG in means PNG renditions out, and
    // a 720 x 180 PNG of grain is the biggest file this pipeline can write: measured at
    // 406 kB on this fixture. The serving route refuses anything over 512 kB, so a store
    // that grew past that would leave an admin looking at a logo the site does not show.
    $photo = imagecreatefromstring(phonePhoto());

    if ($photo === false) {
        throw new RuntimeException('The photo did not decode.');
    }

    $smaller = imagescale($photo, 1600, 1200);

    if ($smaller === false) {
        throw new RuntimeException('The photo did not scale.');
    }

    ob_start();
    imagepng($smaller);
    $png = (string) ob_get_clean();

    app(LogoRenditions::class)->store(stageBrandUpload('photo.png', $png), 'vakproef1', '#123456');

    $files = Storage::disk('public')->allFiles('brand/vakproef1');

    expect($files)->not->toBe([]);

    foreach ($files as $file) {
        expect(Storage::disk('public')->size($file))->toBeLessThan(512 * 1024);
    }
});
