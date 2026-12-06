<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Vakproef\Shared\Infrastructure\Theme\PublicLogo;

/*
 * A brand URL is only cacheable because it changes when the bytes do.
 *
 * `BrandLogoController` answers `Cache-Control: public, max-age=300` and the route's path
 * never changes: a new upload writes new pixels under the same file names. So without a
 * version on the URL the browser keeps what it already holds for five minutes after an
 * upload, and only a hard refresh shows the new mark - the operator's "logo na refresh".
 *
 * What is pinned here: the version is always there, two calls with nothing written in
 * between return the same one (a version that churns would make the cache useless), and a
 * second upload under the same names changes it. The version of a rendition is the version
 * of *that* file, because a rendition is what the browser downloads.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Storage::fake('public');
});

function logoUrl(string $path): string
{
    return (string) app(PublicLogo::class)->url($path);
}

it('carries the version of the file it names', function (): void {
    Storage::disk('public')->put('brand/vakproef1/logo-96.png', str_repeat('a', 64));

    $url = logoUrl('brand/vakproef1/logo-96.png');

    expect($url)->toContain('/brand/vakproef1/logo-96.png')
        ->and($url)->toMatch('/[?&]v=\d+-\d+$/');
});

it('keeps the same version while nothing is written', function (): void {
    Storage::disk('public')->put('brand/vakproef1/logo-96.png', str_repeat('a', 64));

    expect(logoUrl('brand/vakproef1/logo-96.png'))->toBe(logoUrl('brand/vakproef1/logo-96.png'));
});

it('changes the version when a second upload writes new pixels under the same name', function (): void {
    $disk = Storage::disk('public');

    $disk->put('brand/vakproef1/logo-96.png', str_repeat('a', 64));
    $before = logoUrl('brand/vakproef1/logo-96.png');

    // A re-encoded rendition: same name, different picture, so different bytes.
    $disk->put('brand/vakproef1/logo-96.png', str_repeat('b', 96));

    expect(logoUrl('brand/vakproef1/logo-96.png'))->not->toBe($before);
});

it('takes the version of the rendition it links, not of the logo row', function (): void {
    $disk = Storage::disk('public');

    $disk->put('brand/vakproef1/logo-128.png', str_repeat('a', 64));
    $disk->put('brand/vakproef1/logo-32.png', str_repeat('a', 32));
    $disk->put('brand/vakproef1/icon-32.png', str_repeat('a', 16));

    $rendition = (string) app(PublicLogo::class)->rendition('brand/vakproef1/logo-128.png', 32);
    $icon = (string) app(PublicLogo::class)->icon('brand/vakproef1/logo-128.png', 32);

    expect($rendition)->toContain('/brand/vakproef1/logo-32.png')
        ->and($rendition)->toMatch('/[?&]v=32-\d+$/')
        ->and($icon)->toContain('/brand/vakproef1/icon-32.png')
        ->and($icon)->toMatch('/[?&]v=16-\d+$/');
});
