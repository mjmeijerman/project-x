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
