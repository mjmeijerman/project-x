<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Exception\InvalidTheme;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/*
 * The favicon is a token like the logo, and it is the one token that may be an SVG.
 *
 * The reason is the shape: the logo appears in a mail header, where a document that
 * carries script is a surface nobody asked for; a tab icon is drawn at 32 pixels by the
 * browser that already runs the page, and an SVG keeps a small mark sharp there. The two
 * rules are different on purpose, so the test that says "no SVG" and the test that says
 * "SVG is fine" sit in files that name which upload they are about.
 */

/**
 * A complete token set, so a test that is about the icon names only the icon.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function faviconValues(array $overrides = []): array
{
    return array_merge([
        'brand' => 'Vakproef',
        'logo' => null,
        'primary' => '#0a7c4a',
        'secondary' => '#0f172a',
        'accent' => '#38bdf8',
        'success' => '#15803d',
        'warning' => '#b45309',
        'danger' => '#b91c1c',
        'font_stack' => 'instrument-sans',
        'radius' => 8,
        'density' => 'normal',
        'mode' => 'light',
    ], $overrides);
}

it('accepts the extensions a favicon may have, SVG included', function (string $path): void {
    $tokens = ThemeTokens::fromArray(faviconValues(['icon' => $path]));

    expect($tokens->icon)->toBe($path)
        ->and($tokens->toArray()['icon'])->toBe($path);
})->with([
    'brand/vakproef1/favicon.png',
    'brand/vakproef1/favicon.webp',
    'brand/vakproef1/favicon.jpg',
    'brand/vakproef1/favicon.jpeg',
    'brand/vakproef1/favicon.svg',
]);

it('refuses a favicon that is not an image a browser draws', function (string $path): void {
    ThemeTokens::fromArray(faviconValues(['icon' => $path]));
})->with([
    'brand/vakproef1/favicon.ico',
    'brand/vakproef1/favicon.gif',
    'brand/vakproef1/favicon.html',
    'brand/vakproef1/favicon.svg.php',
])->throws(InvalidTheme::class);

it('leaves the icon out of an appearance that never had one', function (): void {
    $tokens = ThemeTokens::fromArray(faviconValues());

    expect($tokens->icon)->toBeNull()
        ->and($tokens->toArray()['icon'])->toBeNull();
});

it('treats a different favicon as a different appearance', function (): void {
    $without = ThemeTokens::fromArray(faviconValues());
    $with = ThemeTokens::fromArray(faviconValues(['icon' => 'brand/vakproef1/favicon.png']));

    expect($without->equals($with))->toBeFalse()
        ->and($with->equals(ThemeTokens::fromArray(faviconValues(['icon' => 'brand/vakproef1/favicon.png']))))->toBeTrue();
});
