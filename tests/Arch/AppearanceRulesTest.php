<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/*
 * Two rules about the skin that only a grep can hold:
 *
 * 1. a colour is written in exactly two places — the palette (the light/dark token
 *    values) and the token value object (the instance's own colours). Anywhere else a
 *    hex or rgba() literal is a colour an admin cannot change and a dark mode cannot
 *    reach, which is the bug this whole PR exists to fix.
 * 2. the appearance settings are rendered as escaped token values, never as markup.
 */

it('writes no colour literal outside the token files', function (): void {
    // The files that *are* the colours: the palette and the shipped token defaults.
    $allowed = [
        'src/Shared/Domain/Theme/Palette.php',
        'src/Shared/Domain/Theme/ThemeTokens.php',
        'resources/scss/_theme.scss',
        'config/theme.php',
        // The per-instance seed values (ADR-0004): data, not a screen.
        'config/instance.php',
    ];

    $offenders = [];

    $paths = array_merge(
        File::allFiles(base_path('app')),
        File::allFiles(base_path('src')),
        File::allFiles(base_path('resources/views')),
    );

    foreach ($paths as $path) {
        $relative = str_replace(base_path().'/', '', $path->getPathname());

        if (in_array($relative, $allowed, true)) {
            continue;
        }

        // #rrggbb, #rgb, #rrggbbaa ... and the rgb()/rgba()/hsl() spellings of the same thing.
        if (preg_match('/(#[0-9a-fA-F]{3,8}\b)|\b(rgba?|hsla?)\(/', $path->getContents()) === 1) {
            $offenders[] = $relative;
        }
    }

    expect($offenders)->toBe([]);
});

it('renders the appearance as escaped custom properties, never as markup', function (): void {
    foreach (File::allFiles(base_path('resources/views')) as $file) {
        expect($file->getContents())->not->toContain('{!!', $file->getPathname());
    }
});

it('previews the appearance with the same components the site uses, not a second renderer', function (): void {
    // ADR-0007: the panel preview *is* the shell. A preview that re-implements a card or
    // a header is a promise the site can quietly stop keeping, and the settings page is
    // exactly where nobody notices until a customer does.
    //
    // The list is the specimen sheet's parts, not the mock page it replaced: the specimen
    // shows one of each shape a person meets (top bar, course card, button, alert, field,
    // progress, token block) instead of a copy of the front page, which was the complaint
    // that started this change. What the rule holds is unchanged - every shape rendered
    // is a component the site renders.
    $preview = File::get(base_path('resources/views/filament/appearance-specimen.blade.php'));

    foreach (['x-shell.header', 'x-shell.course-card', 'x-shell.button', 'x-shell.alert', 'x-shell.field', 'x-shell.progress', 'x-theme-tokens'] as $component) {
        expect($preview)->toContain('<'.$component);
    }

    // No stylesheet of its own, and none of the shell's furniture redrawn: a header
    // rebuilt in the preview would keep promising a nav the site had already dropped.
    expect($preview)->not->toContain('<style')
        ->and($preview)->not->toContain('<nav')
        ->and($preview)->not->toContain('<form')
        ->and($preview)->not->toContain('class="logo"')
        ->and($preview)->not->toContain('class="bar"');
});
