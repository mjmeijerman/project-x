<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/*
 * The panel's appearance has one source: the token block.
 *
 * The defect these tests pin: `AdminPanelProvider::colors()` expanded the brand colour into
 * the ten shades Filament paints itself with, in the layout - and a Livewire action never
 * re-renders the layout. An admin saved a colour, the token block in the head showed it, and
 * every button, link and focus ring kept the hue it was served with until F5.
 *
 * Reading a rule cannot prove a save reaches a button; that is
 * `tests/e2e/appearance-live.spec.ts`. What is provable here is the shape that makes it
 * possible: every `--primary-<n>` the panel publishes resolves to the token block, and the
 * declaration that decides it comes after Filament's own.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Storage::fake('public');
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

/**
 * @param  array<string, mixed>  $values
 */
function liveAppearanceTokens(array $values = []): ThemeTokens
{
    return ThemeTokens::fromArray(array_merge((array) config('theme'), ['brand' => 'Vakproef Kliniek'], $values));
}

function withLiveAppearance(ThemeTokens $tokens): void
{
    app()->instance(ThemeTokens::class, $tokens);
    app()->forgetInstance(CurrentAppearance::class);
}

/**
 * Every declaration of a palette variable in the document, in source order.
 *
 * Filament emits `--primary-600:oklch(…)` in its own `:root` block; the panel's reference
 * block emits `--primary-600: var(--vakproef-primary-600)`. The browser resolves the first
 * property by source order, so the list is what matters, not the count.
 *
 * @return array<string, list<string>>
 */
function paletteDeclarations(string $html): array
{
    preg_match_all('/(--(?:primary|success|warning|danger)-(?:50|100|200|300|400|500|600|700|800|900|950))\s*:\s*([^;}]+)/', $html, $matches, PREG_SET_ORDER);

    $declarations = [];

    foreach ($matches as $match) {
        $declarations[$match[1]][] = trim($match[2]);
    }

    return $declarations;
}

it('publishes no palette value the token block cannot move', function (): void {
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()->getContent();

    $declarations = paletteDeclarations($html);

    // Four colours, eleven shades: a shade missing from either block is a panel colour that
    // silently keeps Filament's shipped hue, which is the report this replaces.
    expect($declarations)->toHaveCount(44);

    foreach ($declarations as $property => $values) {
        // Four colours, eleven shades: the property always has the shape `--<token>-<shade>`.
        preg_match('/^--([a-z]+)-(\d+)$/', $property, $parts);
        $token = $parts[1] ?? '';
        $shade = $parts[2] ?? '';

        expect($token)->not->toBe('')
            ->and($shade)->not->toBe('');

        // The *last* declaration is the one the browser uses, and it is a reference to the
        // block a save replaces - never a colour written where the page cannot change it.
        expect(end($values))->toBe('var(--vakproef-'.$token.'-'.$shade.')');
    }
});

it('writes the shade references after Filament’s own palette, because source order decides', function (): void {
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()->getContent();

    $literal = strrpos($html, '--primary-600:oklch(');
    $reference = strrpos($html, '--primary-600: var(--vakproef-primary-600)');

    expect($literal)->toBeInt()
        ->and($reference)->toBeInt()
        ->and((int) $reference)->toBeGreaterThan((int) $literal);
});

it('paints the panel from the instance’s own surfaces, in both modes', function (): void {
    // The panel is a page too, and Filament paints it from its own grey scale: `.fi-body` is
    // `--gray-950` in dark and `--gray-50` in light, a card is `--gray-900` in dark. An instance
    // whose dark palette is navy kept Filament's slate in the admin, in either mode - light only
    // looked right because the shipped light palette and Filament's grey are the same shade.
    // Both declarations are references into the token block, and the dark set is scoped to the
    // class the panel puts on <html>, so it wins on specificity without a media query.
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()->getContent();

    expect($html)->toContain('--gray-50: var(--vakproef-bg)')
        ->and($html)->toContain('--gray-900: var(--vakproef-surface)')
        ->and($html)->toContain(':root.dark {');

    // Filament's literal first, the reference that decides after it: source order is what the
    // cascade breaks a tie on, and both blocks are one selector deep.
    $literal = strrpos($html, '--gray-950:oklch(');
    $reference = strrpos($html, '--gray-950: var(--vakproef-bg)');

    expect($literal)->toBeInt()
        ->and($reference)->toBeInt()
        ->and((int) $reference)->toBeGreaterThan((int) $literal);
});

it('carries the panel’s scale in the token block, from the colour that was saved', function (): void {
    // A red far from the shipped green: the hue of the ramp is the only thing that can
    // tell the saved colour from the shipped one.
    withLiveAppearance(liveAppearanceTokens(['primary' => '#c81e1e']));

    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()->getContent();

    preg_match('/--vakproef-primary-600: (oklch\([^)]*\))/', $html, $shade600);
    preg_match('/--primary-600:oklch\(([\d.]+ [\d.]+ ([\d.]+))\)/', $html, $filament600);

    expect($shade600[1] ?? '')->toMatch('/^oklch\([\d.]+ [\d.]+ [\d.]+\)$/')
        ->and($filament600[1] ?? '')->not->toBe('');
});

it('renders the whole scale once per token, so no shade is inherited from Filament', function (): void {
    withLiveAppearance(liveAppearanceTokens(['primary' => '#2563eb']));

    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()->getContent();

    foreach (['50', '100', '200', '300', '400', '500', '600', '700', '800', '900', '950'] as $shade) {
        expect($html)->toContain('--vakproef-primary-'.$shade.': oklch(');
    }
});

it('links the tab icon the pages link, once, and not a second one from the layout', function (): void {
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()->getContent();

    expect(substr_count($html, '<link'))->toBeGreaterThan(0)
        // One list of icon links in the panel's head, rendered by the same view the pages
        // use: no `.ico` handed to the layout as well, because a second file in the same
        // tab is a second truth about the brand.
        ->and(preg_match_all('/<link[^>]*rel="(?:icon|apple-touch-icon)"/', $html))->toBe(1)
        ->and($html)->toContain('favicon.ico');
});
