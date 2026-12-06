<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Exception\InvalidTheme;
use Vakproef\Shared\Domain\Theme\Palette;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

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

it('renders the closed token set as custom properties', function (): void {
    $tokens = ThemeTokens::fromArray(themeValues(['logo' => 'brand/vakproef1.webp']));

    // Pinned exactly, and one mode at a time since PR 15: the shared properties come
    // first, then everything that differs between light and dark. A property that
    // appears twice, or a surface that leaks into the shared block, fails here.
    expect($tokens->cssVariables())->toBe([
        '--vakproef-font-stack' => "'Instrument Sans', ui-sans-serif, system-ui, sans-serif",
        '--vakproef-radius' => '8px',
        '--vakproef-density' => 'normal',
        '--vakproef-mode' => 'light',
        '--vakproef-logo-height' => '48px',
        '--vakproef-density-row' => '.75rem',
        '--vakproef-density-section' => '2rem',
        '--vakproef-primary' => '#0a7c4a',
        '--vakproef-secondary' => '#0f172a',
        '--vakproef-accent' => '#38bdf8',
        '--vakproef-success' => '#15803d',
        '--vakproef-warning' => '#b45309',
        '--vakproef-danger' => '#b91c1c',
        '--vakproef-on-primary' => '#ffffff',
        '--vakproef-bg' => '#f8fafc',
        '--vakproef-surface' => '#ffffff',
        '--vakproef-text' => '#0f172a',
        '--vakproef-muted' => '#475569',
        '--vakproef-border' => '#64748b',
    ]);
});

it('spends a density on two spacings, and three densities give three spacings', function (): void {
    // "Dichtheid" was stored, validated and rendered and then used by nothing: a setting
    // that changes nothing is worse than no setting, because it reads as a promise.
    $spacings = [];

    foreach (ThemeTokens::DENSITIES as $density) {
        $tokens = ThemeTokens::fromArray(themeValues(['density' => $density]));

        $variables = $tokens->densityVariables();

        expect($variables)->toHaveCount(2)
            ->and(array_keys($variables))->toBe(['--vakproef-density-row', '--vakproef-density-section'])
            // The chosen density is the one that renders, not the shipped default.
            ->and($tokens->sharedVariables())->toContain($variables['--vakproef-density-row'])
            ->and($tokens->cssVariables()['--vakproef-density'])->toBe($density);

        $spacings[$density] = implode('/', $variables);
    }

    expect(array_unique($spacings))->toHaveCount(3);

    // Denser is not one number scaled: a table row tightens, a section keeps breathing.
    expect(ThemeTokens::DENSITY_SPACING['compact']['row'])->toBe('.4rem')
        ->and(ThemeTokens::DENSITY_SPACING['compact']['section'])->toBe('1.25rem')
        ->and(ThemeTokens::DENSITY_SPACING['roomy']['section'])->toBe('3rem');
});

it('keeps the surfaces out of the shared block, so a mode can differ', function (): void {
    $tokens = ThemeTokens::fromArray(themeValues());

    expect(array_keys($tokens->sharedVariables()))->not->toContain('--vakproef-bg')
        ->and($tokens->variablesForMode('light')['--vakproef-bg'])->toBe(Palette::forMode('light')['background'])
        ->and($tokens->variablesForMode('dark')['--vakproef-bg'])->toBe(Palette::forMode('dark')['background']);
});

it('prefers an override for one mode over the shipped palette', function (): void {
    $tokens = ThemeTokens::fromArray(themeValues([
        'per_mode' => ['dark' => ['background' => '#222222', 'primary' => '#abcdef']],
    ]));

    expect($tokens->variablesForMode('dark')['--vakproef-bg'])->toBe('#222222')
        ->and($tokens->variablesForMode('dark')['--vakproef-primary'])->toBe('#abcdef')
        ->and($tokens->variablesForMode('light')['--vakproef-bg'])->toBe(Palette::forMode('light')['background'])
        ->and($tokens->variablesForMode('light')['--vakproef-primary'])->toBe('#0a7c4a')
        ->and($tokens->overrides('dark', 'background'))->toBeTrue()
        ->and($tokens->overrides('light', 'background'))->toBeFalse();
});

it('computes the readable colour on a filled button instead of trusting white', function (): void {
    $pale = ThemeTokens::fromArray(themeValues(['primary' => '#fde68a']));
    $dark = ThemeTokens::fromArray(themeValues(['primary' => '#0f172a']));

    expect($pale->variablesForMode('light')['--vakproef-on-primary'])->toBe('#0b1220')
        ->and($dark->variablesForMode('light')['--vakproef-on-primary'])->toBe('#ffffff');
});

it('treats "system" as a rule that follows the device, not as a third palette', function (): void {
    $tokens = ThemeTokens::fromArray(themeValues(['mode' => 'system']));

    expect($tokens->followsSystem())->toBeTrue()
        ->and($tokens->paletteMode())->toBe('light')
        ->and($tokens->toArray()['mode'])->toBe('system');
});

it('round trips the per-mode values it was given', function (): void {
    $tokens = ThemeTokens::fromArray(themeValues([
        'per_mode' => ['dark' => ['background' => '#111111'], 'light' => ['text' => '#222222']],
        'logo_height' => 64,
    ]));

    $same = ThemeTokens::fromArray($tokens->toArray());

    expect($same->equals($tokens))->toBeTrue()
        ->and($tokens->toArray()['per_mode'])->toBe([
            'light' => ['text' => '#222222'],
            'dark' => ['background' => '#111111'],
        ])
        ->and($tokens->toArray()['logo_height'])->toBe(64);
});

it('refuses a per-mode value for a token that has no per-mode meaning', function (): void {
    expect(fn () => ThemeTokens::fromArray(themeValues(['per_mode' => ['dark' => ['radius' => '#123456']]])))
        ->toThrow(InvalidTheme::class, 'THEME_PER_MODE_DARK names "radius"');
});

it('refuses a per-mode value for a mode it does not ship', function (): void {
    expect(fn () => ThemeTokens::fromArray(themeValues(['per_mode' => ['sepia' => ['background' => '#123456']]])))
        ->toThrow(InvalidTheme::class, 'THEME_PER_MODE has a value for "sepia"');
});

it('refuses a logo height outside the range the renditions cover', function (): void {
    expect(fn () => ThemeTokens::fromArray(themeValues(['logo_height' => 8])))
        ->toThrow(InvalidTheme::class, 'THEME_LOGO_HEIGHT must be a number of pixels between 16 and 96.');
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
        ->toThrow(InvalidTheme::class, 'THEME_MODE must be one of: light, dark, system.');
});

it('names itself when it refuses a token', function (): void {
    try {
        ThemeTokens::fromArray(themeValues(['mode' => 'sepia']));
    } catch (InvalidTheme $invalid) {
        expect($invalid->errorCode())->toBe('invalid_theme');
    }
});

it('reads per-mode values that arrive as the stored JSON string', function (): void {
    // A repository row hands the column back as an array after the cast; a hand-written
    // row, a config file or a fixture hands back the string. Both mean the same thing.
    $tokens = ThemeTokens::fromArray(array_merge(themeValues(), [
        'per_mode' => json_encode(['dark' => ['background' => '#101010']]),
    ]));

    expect($tokens->surfaces('dark')['background'])->toBe('#101010')
        ->and($tokens->toArray()['per_mode']['dark']['background'])->toBe('#101010');

    // Unparsable JSON is not a reason to fail a page: the shipped palette renders.
    $broken = ThemeTokens::fromArray(array_merge(themeValues(), ['per_mode' => '{not json']));

    expect($broken->surfaces('dark')['background'])->toBe(ThemeTokens::fromArray(themeValues())->surfaces('dark')['background']);
});

it('answers the colour of a token in a mode, whether it is a brand colour or a surface', function (): void {
    $tokens = ThemeTokens::fromArray(array_merge(themeValues(), [
        'primary' => '#123456',
        'per_mode' => ['dark' => ['background' => '#101010', 'primary' => '#abcdef']],
    ]));

    // A brand colour: shared unless this mode overrides it.
    expect($tokens->colour('primary', 'light'))->toBe('#123456')
        ->and($tokens->colour('primary', 'dark'))->toBe('#abcdef')
        // A surface: always per mode.
        ->and($tokens->colour('background', 'dark'))->toBe('#101010')
        ->and($tokens->colour('background', 'light'))->toBe(ThemeTokens::fromArray(themeValues())->surfaces('light')['background']);
});

it('renders the shipped palette of a mode as custom properties, with no instance values', function (): void {
    $light = ThemeTokens::paletteVariables('light');
    $dark = ThemeTokens::paletteVariables('dark');

    expect($light)->toHaveKeys(['--vakproef-bg', '--vakproef-surface', '--vakproef-text', '--vakproef-muted', '--vakproef-border'])
        ->and($light['--vakproef-bg'])->toBe(Palette::forMode('light')['background'])
        ->and($dark['--vakproef-text'])->toBe(Palette::forMode('dark')['text'])
        // The print stylesheet uses these: a palette that is the same in both modes
        // would mean printing nothing changed.
        ->and($light)->not->toBe($dark);
});
