<?php

declare(strict_types=1);

use Vakproef\Shared\Domain\Theme\ThemeTokens;

/*
|--------------------------------------------------------------------------
| Theme tokens
|--------------------------------------------------------------------------
|
| The bounded set of design tokens an instance may change (ADR-0004). The values
| are validated when the configuration loads, so a typo fails the deploy instead
| of painting the panel magenta. Nothing here is free-form: no CSS, no HTML, no
| JavaScript, and the shell renders the set as CSS custom properties.
|
| The values below are the shipped defaults, the same in every deployment; the
| environment makes them an instance's own (THEME_*), and the brand falls back to
| the instance's name-side configuration. Nothing here is keyed by customer.
|
*/

/** @var array{name: string, brand: string, locale: string, seeded_overrides: array<string, string>} $instance */
$instance = require __DIR__.'/instance.php';

/**
 * An environment value that is allowed to be absent.
 */
$env = static function (string $key, string $default): string {
    $value = env($key);

    return is_string($value) && $value !== '' ? $value : $default;
};

$logo = env('THEME_LOGO');

return ThemeTokens::fromArray([
    'brand' => $env('THEME_BRAND', $instance['brand']),
    'logo' => is_string($logo) ? $logo : null,
    'primary' => $env('THEME_PRIMARY', '#0a7c4a'),
    'secondary' => $env('THEME_SECONDARY', '#0f172a'),
    'accent' => $env('THEME_ACCENT', '#38bdf8'),
    'success' => $env('THEME_SUCCESS', '#15803d'),
    'warning' => $env('THEME_WARNING', '#b45309'),
    'danger' => $env('THEME_DANGER', '#b91c1c'),
    'font_stack' => $env('THEME_FONT_STACK', 'instrument-sans'),
    'radius' => env('THEME_RADIUS', 8),
    'density' => $env('THEME_DENSITY', 'normal'),
    // The shipped default follows the visitor's operating system: an instance that
    // wants one palette pinned sets THEME_MODE=light or THEME_MODE=dark.
    'mode' => $env('THEME_MODE', 'system'),
    'logo_height' => (int) $env('THEME_LOGO_HEIGHT', (string) ThemeTokens::LOGO_HEIGHT_DEFAULT),
])->toArray();
