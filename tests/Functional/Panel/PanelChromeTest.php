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
        ->and($html)->toContain('--radius-sm: calc(var(--vakproef-radius) / 2)')
        ->and($html)->toContain('--radius-md: calc(var(--vakproef-radius) / 2)')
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
    Storage::disk('public')->put('brand/demo/logo-128.png', 'png');

    withPanelTokens(panelTokens(['logo' => 'brand/demo/logo-128.png']));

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
            expect(trim($value))->toStartWith('var(');
        }
    }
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
