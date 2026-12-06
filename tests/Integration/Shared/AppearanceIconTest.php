<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Vakproef\Shared\Domain\Appearance\Appearance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;
use Vakproef\Shared\Infrastructure\Appearance\EloquentAppearanceRepository;
use Vakproef\Shared\Infrastructure\Theme\FaviconRenditions;
use Vakproef\Shared\Infrastructure\Theme\InvalidFavicon;
use Vakproef\Shared\Infrastructure\Theme\InvalidLogo;
use Vakproef\Shared\Infrastructure\Theme\LogoRenditions;
use Vakproef\Shared\Infrastructure\Theme\PublicIcon;
use Vakproef\Shared\Infrastructure\Theme\Raster;

/*
 * The favicon column, and the two uploads that write into it.
 *
 * The row is data: what it stores is what the instance serves, so a path that is not one
 * directory under brand/ has to be refused on the way out, not only on the way in.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Storage::fake('public');
});

/**
 * Stages a file on the local disk the way the panel's upload does, and returns its path.
 */
function stageUpload(string $name, string $contents): string
{
    Storage::disk('local')->put('appearance-uploads/'.$name, $contents);

    return 'appearance-uploads/'.$name;
}

it('keeps a favicon path on the appearance row, next to the logo', function (): void {
    $tokens = ThemeTokens::fromArray([...config('theme'), 'icon' => 'brand/vakproef1/favicon.png']);

    $appearance = Appearance::apply('vakproef1', $tokens, at('2026-01-01 09:00:00'));

    app(EloquentAppearanceRepository::class)->save($appearance);

    $loaded = app(EloquentAppearanceRepository::class)->load('vakproef1');

    expect($loaded)->not->toBeNull()
        ->and($loaded?->tokens()->icon)->toBe('brand/vakproef1/favicon.png')
        ->and($loaded?->tokens()->logo)->toBeNull();
});

it('refuses an SVG logo with a Dutch sentence and an English log line', function (): void {
    $path = stageUpload('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

    $refused = null;

    try {
        app(LogoRenditions::class)->store($path, 'vakproef1');
    } catch (InvalidLogo $error) {
        $refused = $error;
    }

    expect($refused)->not->toBeNull();

    // Two audiences, two sentences: the admin reads their own language, the log keeps
    // the line a developer can grep for.
    expect($refused?->sentence())->toBe(__('panel.brand.svg_logo_refused'))
        ->and($refused?->getMessage())->toContain('logo:');

    expect(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe([]);
});

it('refuses a favicon above its own limit, before it writes anything', function (): void {
    $path = stageUpload('favicon.png', str_repeat('x', Raster::MAX_UPLOAD_BYTES + 1));

    expect(fn () => app(FaviconRenditions::class)->store($path, 'vakproef1'))
        ->toThrow(InvalidFavicon::class);

    expect(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe([]);
});

it('serves no icon for a stored path that walks out of brand/', function (): void {
    $tokens = ThemeTokens::fromArray([...config('theme'), 'icon' => 'brand/vakproef1/../../secret.png']);

    $appearance = Appearance::apply('vakproef1', $tokens, at('2026-01-01 09:00:00'));
    app(EloquentAppearanceRepository::class)->save($appearance);

    $icon = app(PublicIcon::class);

    expect($icon->state('brand/vakproef1/../../secret.png', null))->toBe(PublicIcon::STATE_DEFAULT)
        ->and($icon->url('brand/vakproef1/../../secret.png', null))->toBe(asset('favicon.ico'))
        // Nothing from the stored path reaches the page: no traversal, no absolute path.
        ->and(implode(' ', array_column($icon->links('brand/vakproef1/../../secret.png', null), 'href')))
        ->not->toContain('secret');
});
