<?php

declare(strict_types=1);

use App\Filament\Pages\AppearanceSettings;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportFileUploads\FileUploadConfiguration;
use Livewire\Livewire;
use Vakproef\Shared\Infrastructure\Theme\Raster;

/*
 * The upload field accepts what a person has, and refuses with a sentence about the
 * input ceiling.
 *
 * The report: "ik krijg nu een error bij favicon dat het bestand te groot is." The 512 kB
 * was applied to the picked file, so a normal photo died in validation - before the code
 * that crops and shrinks ever ran. These tests are about that boundary: a 5 MB photo has
 * to reach the handler, and the only refusal left has to name 12 MB, in the language the
 * admin reads.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Storage::fake('public');
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

/**
 * A 4032 x 3024 JPEG of about 5.6 MB: 4x4 blocks of random colour.
 *
 * Blocks and not per-pixel noise, because a smooth picture compresses to nothing and
 * this file has to be the size of the thing the operator actually picks. The same helper
 * exists in the integration suite, where the stored pixels are asserted; here the point
 * is only that the file gets past validation.
 */
function fiveMegabytePhoto(): string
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

    ob_start();
    imagejpeg($image, null, 82);

    return (string) ob_get_clean();
}

/**
 * Bytes of an ini size, so "16M" and 16777216 are the same number in an assertion.
 */
function iniBytes(string $value): int
{
    $number = (int) $value;

    return match (strtolower(substr(trim($value), -1))) {
        'g' => $number * 1024 ** 3,
        'm' => $number * 1024 ** 2,
        'k' => $number * 1024,
        default => $number,
    };
}

it('lets a 5 MB phone photo reach the favicon store instead of dying in validation', function (): void {
    $photo = fiveMegabytePhoto();

    expect(strlen($photo))->toBeGreaterThanOrEqual(5_000_000);

    Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.icon', UploadedFile::fake()->createWithContent('photo.jpg', $photo))
        ->call('save')
        ->assertHasNoFormErrors();

    // The end of the chain is a stored rendition, not a stored photograph: 180 pixels
    // and a few tens of kilobytes, which is what the field's ceiling is *for*.
    expect(Storage::disk('public')->allFiles('brand/vakproef1'))
        ->toContain('brand/vakproef1/favicon-180.png')
        ->and(Storage::disk('public')->size('brand/vakproef1/favicon-180.png'))->toBeLessThan(200 * 1024);
});

it('lets the same 5 MB photo through the logo field', function (): void {
    Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.logo', UploadedFile::fake()->createWithContent('photo-logo.jpg', fiveMegabytePhoto()))
        ->call('save')
        ->assertHasNoFormErrors();

    $stored = Storage::disk('public')->allFiles('brand/vakproef1');

    expect($stored)->not->toBe([]);

    foreach ($stored as $path) {
        [$width] = getimagesize(Storage::disk('public')->path($path)) ?: [0, 0];

        expect($width)->toBeLessThanOrEqual(1200);
    }
});

it('names 12 MB in Dutch when the file is above the ceiling', function (): void {
    $component = Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.icon', UploadedFile::fake()->create('huge.jpg', 13_000, 'image/jpeg'))
        ->call('save')
        ->assertHasFormErrors(['icon']);

    $messages = $component->errors()->get('data.icon');

    expect($messages)->toBe([__('panel.brand.favicon_too_large')])
        ->and($messages[0])->toContain('12 MB')
        // Not the number in kilobytes, and not a request to shrink the file: the ceiling
        // is the server's, and above it the answer is "pick another file".
        ->and($messages[0])->not->toContain('12288')
        ->and(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe([]);
});

it('names 12 MB in English when the panel is English', function (): void {
    app()->setLocale('en');

    $component = Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.logo', UploadedFile::fake()->create('huge.jpg', 13_000, 'image/jpeg'))
        ->call('save')
        ->assertHasFormErrors(['logo']);

    $messages = $component->errors()->get('data.logo');

    expect($messages)->toBe([__('panel.brand.logo_too_large')])
        ->and($messages[0])->toContain('12 MB');
});

it('keeps the product ceiling below the transport, and the transport inside PHP', function (): void {
    // Three doors the same file has to fit through, and they may not disagree: the field
    // (12 MB, the sentence an admin reads), Livewire's temporary upload (the transport),
    // and PHP (upload_max_filesize / post_max_size).
    $rules = FileUploadConfiguration::rules();
    $max = null;

    foreach ($rules as $rule) {
        if (str_starts_with((string) $rule, 'max:')) {
            $max = (int) substr((string) $rule, 4);
        }
    }

    expect($max)->not->toBeNull()
        // The transport is looser than the product, deliberately: when it was 12 MB it
        // refused first, in kilobytes and in English, and the field's own sentence never
        // reached the person who picked the file.
        ->and($max)->toBeGreaterThan(Raster::MAX_UPLOAD_KILOBYTES)
        // And the transport fits inside PHP, so no upload is ever stopped by an ini limit
        // with a blank error page instead of a sentence.
        ->and($max * 1024)->toBeLessThanOrEqual(iniBytes((string) ini_get('upload_max_filesize')))
        ->and($max * 1024)->toBeLessThanOrEqual(iniBytes((string) ini_get('post_max_size')));
});
