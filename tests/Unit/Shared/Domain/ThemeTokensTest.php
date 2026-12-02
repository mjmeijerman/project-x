<?php

declare(strict_types=1);

use Credentia\Shared\Domain\Exception\InvalidTheme;
use Credentia\Shared\Domain\Theme\ThemeTokens;

/*
 * The token set is the whole theming surface an instance has, so the tests here are
 * about the two things that matter: a valid set renders, and anything outside the
 * closed set stops the boot with an error that names the token.
 */

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function themeValues(array $overrides = []): array
{
    return array_merge([
        'brand' => 'Credentia',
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

it('renders the closed token set as custom properties', function (): void {
    $tokens = ThemeTokens::fromArray(themeValues(['logo' => 'brand/huisarts.webp']));

    expect($tokens->cssVariables())->toBe([
        '--credentia-primary' => '#0a7c4a',
        '--credentia-secondary' => '#0f172a',
        '--credentia-accent' => '#38bdf8',
        '--credentia-success' => '#15803d',
        '--credentia-warning' => '#b45309',
        '--credentia-danger' => '#b91c1c',
        '--credentia-font-stack' => "'Instrument Sans', ui-sans-serif, system-ui, sans-serif",
        '--credentia-radius' => '8px',
        '--credentia-density' => 'normal',
        '--credentia-mode' => 'light',
    ]);
});

it('round trips through an array and compares by value', function (): void {
    $tokens = ThemeTokens::fromArray(themeValues());
    $same = ThemeTokens::fromArray($tokens->toArray());
    $other = ThemeTokens::fromArray(themeValues(['primary' => '#123456']));

    expect($tokens->equals($same))->toBeTrue()
        ->and($tokens->equals($other))->toBeFalse()
        ->and($tokens->toArray()['radius'])->toBe(8);
});

it('treats an empty logo as no logo at all', function (): void {
    expect(ThemeTokens::fromArray(themeValues(['logo' => '']))->logo)->toBeNull();
});

it('refuses an empty brand name', function (): void {
    expect(fn () => ThemeTokens::fromArray(themeValues(['brand' => '  '])))
        ->toThrow(InvalidTheme::class, 'theme: the brand name cannot be empty.');
});

it('refuses a colour that is not #rrggbb', function (): void {
    expect(fn () => ThemeTokens::fromArray(themeValues(['primary' => '#0a7c4'])))
        ->toThrow(InvalidTheme::class, 'THEME_PRIMARY must be a colour of the form #rrggbb, "#0a7c4" given.');
});

it('refuses a logo that is not a shipped image type', function (): void {
    expect(fn () => ThemeTokens::fromArray(themeValues(['logo' => 'brand/logo.gif'])))
        ->toThrow(InvalidTheme::class, 'THEME_LOGO must be a .png, .jpg, .jpeg, .webp file, "brand/logo.gif" given.');
});

it('refuses a font stack outside the allow-list', function (): void {
    expect(fn () => ThemeTokens::fromArray(themeValues(['font_stack' => 'comic-sans'])))
        ->toThrow(InvalidTheme::class, 'THEME_FONT_STACK must be one of: instrument-sans, system, serif.');
});

it('refuses a radius outside zero to thirty-two', function (): void {
    expect(fn () => ThemeTokens::fromArray(themeValues(['radius' => 40])))
        ->toThrow(InvalidTheme::class, 'THEME_RADIUS must be a number of pixels between 0 and 32.');
});

it('refuses an unknown density', function (): void {
    expect(fn () => ThemeTokens::fromArray(themeValues(['density' => 'spacious'])))
        ->toThrow(InvalidTheme::class, 'THEME_DENSITY must be one of: compact, normal, roomy.');
});

it('refuses an unknown mode', function (): void {
    expect(fn () => ThemeTokens::fromArray(themeValues(['mode' => 'sepia'])))
        ->toThrow(InvalidTheme::class, 'THEME_MODE must be one of: light, dark.');
});

it('names itself when it refuses a token', function (): void {
    try {
        ThemeTokens::fromArray(themeValues(['mode' => 'sepia']));
    } catch (InvalidTheme $invalid) {
        expect($invalid->errorCode())->toBe('invalid_theme');
    }
});
