<?php

declare(strict_types=1);

namespace Vakproef\Shared\Domain\Theme;

/**
 * WCAG 2.2 relative luminance and contrast ratio, in the domain and nowhere else.
 *
 * The panel warns before a save and the shipped palettes are asserted by a test, so
 * both have to agree on the arithmetic: one formula here, one implementation of it.
 * Pure arithmetic on `#rrggbb`, no framework, no rounding until the end.
 */
final readonly class Contrast
{
    /**
     * Body text: WCAG 2.2 AA for normal text.
     */
    public const BODY = 4.5;

    /**
     * Large text, icons and UI borders: WCAG 2.2 AA for non-text and large text.
     */
    public const UI = 3.0;

    /**
     * The contrast ratio between two colours, from 1.0 to 21.0.
     */
    public static function ratio(string $foreground, string $background): float
    {
        $light = self::luminance($foreground);
        $dark = self::luminance($background);

        if ($light < $dark) {
            [$light, $dark] = [$dark, $light];
        }

        return ($light + 0.05) / ($dark + 0.05);
    }

    /**
     * Relative luminance of one colour, as WCAG defines it (sRGB, linearised).
     */
    public static function luminance(string $hex): float
    {
        if (preg_match('/^#(?<r>[0-9a-f]{2})(?<g>[0-9a-f]{2})(?<b>[0-9a-f]{2})$/i', $hex, $match) !== 1) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a #rrggbb colour', $hex));
        }

        $channels = [];

        foreach (['r', 'g', 'b'] as $channel) {
            $value = hexdec($match[$channel]) / 255;

            $channels[] = $value <= 0.04045
                ? $value / 12.92
                : (($value + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * Whether the ratio clears a minimum. Compared on the ratio rounded the way it is
     * printed, so a pair that shows "4.50:1" is not refused for being 4.4999.
     */
    public static function passes(float $ratio, float $minimum): bool
    {
        return round($ratio, 2) >= $minimum;
    }
}
