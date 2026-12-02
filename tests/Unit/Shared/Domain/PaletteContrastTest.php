<?php

declare(strict_types=1);

use Credentia\Shared\Domain\Theme\Palette;

/*
 * The palettes are the only colours in the code that no admin can change, so they are
 * the ones that must be readable by construction. Contrast is measured with the WCAG
 * formula, not eyeballed: 4.5:1 for body text, 3:1 for large text and for the borders
 * that carry meaning (WCAG 2.2, 1.4.3 and 1.4.11).
 */

/**
 * Relative luminance of #rrggbb, WCAG 2.2 definition.
 */
function luminance(string $colour): float
{
    $channels = [];

    foreach ([1, 3, 5] as $offset) {
        $value = hexdec(substr($colour, $offset, 2)) / 255;
        $channels[] = $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    }

    return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
}

function contrast(string $foreground, string $background): float
{
    $first = luminance($foreground);
    $second = luminance($background);

    return (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
}

it('keeps body text readable on every background of each palette', function (string $mode): void {
    $palette = Palette::forMode($mode);

    expect(contrast($palette['text'], $palette['background']))->toBeGreaterThanOrEqual(4.5, sprintf('%s: body text on the page', $mode))
        ->and(contrast($palette['text'], $palette['surface']))->toBeGreaterThanOrEqual(4.5, sprintf('%s: body text on a card', $mode));
})->with(Palette::MODES);

it('keeps muted text and borders at large-text contrast', function (string $mode): void {
    $palette = Palette::forMode($mode);

    // "muted" is the secondary sentence under a heading, and "border" is what marks an
    // input's edge: both are non-text or large-text contrast at 3:1, never less.
    expect(contrast($palette['muted'], $palette['background']))->toBeGreaterThanOrEqual(3.0, sprintf('%s: muted text', $mode))
        ->and(contrast($palette['muted'], $palette['surface']))->toBeGreaterThanOrEqual(3.0, sprintf('%s: muted text on a card', $mode))
        ->and(contrast($palette['border'], $palette['background']))->toBeGreaterThanOrEqual(3.0, sprintf('%s: border on the page', $mode))
        ->and(contrast($palette['border'], $palette['surface']))->toBeGreaterThanOrEqual(3.0, sprintf('%s: border on a card', $mode));
})->with(Palette::MODES);

it('does not reuse one palette for both modes', function (): void {
    // A dark mode that renders the light tokens is the bug this test exists to catch.
    expect(Palette::forMode('dark'))->not->toBe(Palette::forMode('light'));
});

it('refuses a mode it does not ship', function (): void {
    expect(fn () => Palette::forMode('sepia'))->toThrow(InvalidArgumentException::class);
});
