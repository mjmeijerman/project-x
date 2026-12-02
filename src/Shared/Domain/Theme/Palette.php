<?php

declare(strict_types=1);

namespace Credentia\Shared\Domain\Theme;

/**
 * The two palettes every screen is painted from: one light, one dark.
 *
 * These are the only colour literals in the skin. A view, a panel page and a
 * stylesheet read the custom properties built from them, and a grep test fails the
 * build when a colour appears anywhere else — that is what keeps dark mode from
 * being a later polish on one page and a white hole on the next.
 *
 * The pairs are chosen for contrast, and the contrast is asserted (not eyeballed) in
 * tests/Unit/Shared/Domain/PaletteContrastTest.php: body text on the page background
 * is at least 4.5:1, large text and UI borders at least 3:1, in both palettes.
 */
final readonly class Palette
{
    public const MODES = ['light', 'dark'];

    /**
     * role => colour, for the light palette. #ffffff is a token here and nowhere else.
     */
    public const LIGHT = [
        'background' => '#f8fafc',
        'surface' => '#ffffff',
        'text' => '#0f172a',
        'muted' => '#475569',
        'border' => '#64748b',
    ];

    public const DARK = [
        'background' => '#0b1220',
        'surface' => '#141f31',
        'text' => '#e8eef8',
        'muted' => '#a8b8cd',
        'border' => '#6b7f99',
    ];

    /**
     * @return array<string, string>
     */
    public static function forMode(string $mode): array
    {
        // No silent fallback: a mode that is not in MODES is a bug in the caller, and
        // answering with the light palette would hide it.
        return match ($mode) {
            'light' => self::LIGHT,
            'dark' => self::DARK,
            default => throw new \InvalidArgumentException(sprintf('unknown mode "%s", expected one of %s', $mode, implode(', ', self::MODES))),
        };
    }
}
