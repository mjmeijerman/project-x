<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Vakproef\Shared\Application\Appearance\CurrentAppearance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/*
 * The panel's own chrome: the name under the logo, and the rounding token reaching the
 * boxes Filament draws itself.
 *
 * Neither can be proved by reading a rule - the panel's stylesheet is not ours, and the
 * logo template belongs to the vendor - so what is pinned here is the markup the head and
 * the top bar actually emit, plus the rule that keeps the second one true: a panel view
 * writes a token, never a radius.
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
function panelTokens(array $values = []): ThemeTokens
{
    return ThemeTokens::fromArray(array_merge((array) config('theme'), ['brand' => 'Vakproef Kliniek'], $values));
}

function withPanelTokens(ThemeTokens $tokens): void
{
    app()->instance(ThemeTokens::class, $tokens);
    app()->forgetInstance(CurrentAppearance::class);
}

it('derives the panel’s whole radius scale from the saved token', function (): void {
    withPanelTokens(panelTokens(['radius' => 12]));

    $html = $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()->getContent();

    // The scale, not one box: Filament draws cards, buttons, inputs, modals and badges
    // from these four properties, so this is the rule and the report's top bar is an
    // instance of it.
    expect($html)->toContain('--radius-lg: var(--vakproef-radius)')
        ->and($html)->toContain('--radius-xl: var(--vakproef-radius)')
        // The half step is derived once, in the token block; the scale reads the step.
        ->and($html)->toContain('--vakproef-radius-sm: calc(var(--vakproef-radius) / 2)')
        ->and($html)->toContain('--radius-sm: var(--vakproef-radius-sm)')
        ->and($html)->toContain('--radius-md: var(--vakproef-radius-sm)')
        // ... and the top bar takes it explicitly, because Filament draws that one square.
        ->and($html)->toContain('border-radius: var(--vakproef-radius)')
        ->and($html)->toContain('--vakproef-radius: 12px');
});

it('renders the radius rule after Filament’s own stylesheet, because source order decides', function (): void {
    $html = $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()->getContent();

    // The panel's own stylesheet, as the head links it: everything Filament draws reads
    // its radius from this file, so a rule that lands before it is a rule that loses.
    $stylesheet = strpos((string) $html, 'css/filament/filament/app.css');
    $rule = strpos((string) $html, '--radius-lg: var(--vakproef-radius)');

    expect($stylesheet)->toBeInt()
        ->and($rule)->toBeInt()
        ->and((int) $rule)->toBeGreaterThan((int) $stylesheet);
});

it('gives the head’s token block an id, so a save can hand the page a new one', function (): void {
    // The block is replaced by id after Save (AppearanceSettings::reemit). Without the id
    // the panel keeps the tokens it was first served with until someone presses F5.
    $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()
        ->assertSee('id="vakproef-panel-tokens"', false);
});

it('puts the instance’s name under the logo, and only when there is a logo', function (): void {
    withPanelTokens(panelTokens());

    // No logo: Filament renders the name in the logo's place, and a second copy of it
    // would be two brands in one bar.
    $this->actingAs(anAdmin(), 'admin')->get('/admin')
        ->assertOk()
        ->assertDontSee('data-panel-brand', false);
});

it('states the brand under an uploaded logo, in the panel’s type scale', function (): void {
    Storage::disk('public')->put('brand/vakproef1/logo-128.png', 'png');

    withPanelTokens(panelTokens(['logo' => 'brand/vakproef1/logo-128.png']));

    $this->actingAs(anAdmin(), 'admin')->get('/admin')
        ->assertOk()
        // The name is the instance's, and it is the logo's own alt text that says the
        // same thing: one brand, two places.
        ->assertSee('<span class="vp-panel-brand" data-panel-brand title="Vakproef Kliniek">Vakproef Kliniek</span>', false)
        ->assertSee('Vakproef Kliniek logo', false)
        // Under the logo, not beside it, and capped so a wordmark cannot push the bar.
        ->assertSee('flex-direction: column', false)
        ->assertSee('text-overflow: ellipsis', false)
        ->assertSee('font-size: var(--text-xs)', false);
});

/**
 * Every first-party panel view, minus the cropper.
 *
 * The cropper's radii are on feat/panel-cropper: the browser test that owns that blade is
 * #38's, and two branches editing it is how a test and the code it tests get out of step.
 *
 * @return list<string>
 */
function panelViews(): array
{
    $views = [];

    foreach ([resource_path('views/filament'), resource_path('views/filament/pages')] as $directory) {
        foreach ((array) glob($directory.'/*.blade.php') as $file) {
            if (is_string($file) && ! str_ends_with($file, 'logo-cropper.blade.php')) {
                $views[] = $file;
            }
        }
    }

    return $views;
}

it('never writes a radius literal in a panel view, only the token', function (): void {
    $views = panelViews();

    expect($views)->not->toBeEmpty();

    foreach ($views as $view) {
        preg_match_all('/border-radius:\s*([^;"\n}]+)/', (string) file_get_contents($view), $matches);
        /** @var list<string> $written */
        $written = $matches[1] ?? [];

        foreach ($written as $value) {
            $value = trim($value);

            // The token family, and nothing else: `--vakproef-radius` itself, a step of
            // it, or a step of Filament's own scale - which panel-radius.blade.php
            // derives from the token. `var(--something-else)` is not a radius.
            expect($value)->toMatch('/^var\(--(?:vakproef-)?radius(?:-[a-z]+)?\)$/');

            // And no measurement anywhere in the value: a number with a CSS length unit
            // is a second truth about the shape, whatever it is nested in.
            expect($value)->not->toMatch('/\d(?:\.\d+)?\s*(?:px|rem|em|pt|pc|in|cm|mm|ex|ch|vh|vw|vmin|vmax|%)/i');
        }
    }
});

it('derives the smaller radius steps once, in the token block, and asks for them by name', function (): void {
    // One rule does the arithmetic; every surface writes the step it wants. A `calc()`
    // in a surface is the derivation leaking out of the block again - the bug this test
    // was born from.
    $rule = (string) file_get_contents(resource_path('views/filament/panel-radius.blade.php'));

    expect($rule)->toMatch('/--vakproef-radius-sm:\s*calc\(var\(--vakproef-radius\)\s*\/\s*2\)/');
    expect($rule)->toMatch('/--vakproef-radius-xs:\s*calc\(var\(--vakproef-radius\)\s*\/\s*4\)/');

    foreach (panelViews() as $view) {
        if (str_ends_with($view, 'panel-radius.blade.php')) {
            continue; // the block is where the arithmetic is allowed to live
        }

        expect((string) file_get_contents($view))->not->toContain('calc(var(--vakproef-radius)');
    }
});

it('takes the logo’s height from the token, so a save can move it', function (): void {
    Storage::disk('public')->put('brand/vakproef1/logo-128.png', 'png');

    withPanelTokens(panelTokens(['logo' => 'brand/vakproef1/logo-128.png', 'logo_height' => 72]));

    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()->getContent();

    preg_match('/<img[^>]*fi-logo[^>]*>/', $html, $match);

    $tag = $match[0] ?? '';

    // Filament writes this attribute while the layout renders, and a Livewire save never
    // re-renders the layout: a pixel value there is the operator's "hoogte van het logo pas
    // na refresh". The token's name is safe on the page, a copy of its value is not.
    expect($tag)->toContain('fi-logo')
        ->and($tag)->toContain('height: var(--vakproef-logo-height)')
        ->and($tag)->not->toMatch('/height:\s*\d+(?:\.\d+)?(?:px|rem)/');
});

it('renders no name, number or measurement of its own into the panel’s radius rule', function (): void {
    // The file names the elements that spend the token and nothing else; the value comes
    // from the token block in the head, which is the only place a value is written.
    preg_match_all('/border-radius:\s*([^;]+);/', (string) file_get_contents(resource_path('views/filament/panel-radius.blade.php')), $matches);
    /** @var list<string> $written */
    $written = $matches[1] ?? [];

    expect($written)->not->toBeEmpty();

    foreach ($written as $value) {
        expect(trim($value))->toBe('var(--vakproef-radius)');
    }
});
