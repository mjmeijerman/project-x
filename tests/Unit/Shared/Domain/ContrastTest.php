<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Theme\Contrast;

/*
 * The measuring stick the contrast warnings are drawn with (ADR-0007).
 *
 * It is small enough to look obviously right, which is exactly why it is pinned: a
 * ratio that is subtly wrong turns a warning into a reassurance.
 */

it('measures the ratio of two colours, in either order', function (): void {
    // Black on white is the definition's 21:1, and white on black is the same number.
    expect(Contrast::ratio('#000000', '#ffffff'))->toBe(21.0)
        ->and(Contrast::ratio('#ffffff', '#000000'))->toBe(21.0)
        ->and(Contrast::ratio('#ffffff', '#ffffff'))->toBe(1.0);
});

it('passes a pair at or above the minimum and fails it below', function (): void {
    // #767676 on white is 4.54:1 - the usual "just clears 4.5" grey.
    $ratio = Contrast::ratio('#767676', '#ffffff');

    expect(Contrast::passes($ratio, Contrast::BODY))->toBeTrue()
        ->and(Contrast::passes(4.49, Contrast::BODY))->toBeFalse()
        // Rounded to two decimals first, and pinned so the boundary stays a decision
        // rather than a floating-point accident.
        ->and(Contrast::passes(4.5, Contrast::BODY))->toBeTrue()
        ->and(Contrast::passes(4.496, Contrast::BODY))->toBeTrue()
        // The same pair clears the 3:1 line for large text and borders.
        ->and(Contrast::passes($ratio, Contrast::UI))->toBeTrue();
});

it('refuses anything that is not #rrggbb instead of guessing', function (): void {
    expect(fn (): float => Contrast::luminance('#12345'))->toThrow(InvalidArgumentException::class)
        ->and(fn (): float => Contrast::luminance('white'))->toThrow(InvalidArgumentException::class);
});
