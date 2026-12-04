<?php

declare(strict_types=1);

use App\Filament\Pages\AppearanceSettings;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/*
 * A bounded field says its bounds before it refuses them.
 *
 * The operator report: "bij Afronding is niet duidelijk dat het max 32 mag zijn zonder
 * dat je op opslaan klikt". The answer is not one hint - it is the same sentence in three
 * places (under the label, on the input's own min/max, and in the refusal), from one
 * source, and it holds for every bounded numeric token on the page, not just Afronding.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Storage::fake('public');
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

it('states the bounds of the rounding field before anything is saved', function (): void {
    $html = $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/appearance')
        ->assertOk()
        ->assertSee(__('panel.shape.radius_bounds'))
        // ... and the field itself cannot be steered past them, so the browser refuses
        // before the request is even built.
        ->assertSeeHtml('max="'.ThemeTokens::RADIUS_MAX.'"')
        ->getContent();

    expect($html)->toContain('min="'.ThemeTokens::RADIUS_MIN.'"');
});

it('states the bounds of the logo height in the same shape', function (): void {
    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/appearance')
        ->assertOk()
        ->assertSee(__('panel.brand.logo_height_bounds'))
        // The sentence about the logo never being scaled up is an aside, not the bound:
        // the field says both, and the refusal repeats only the first.
        ->assertSee(__('panel.brand.logo_height_help'))
        ->assertSeeHtml('max="'.ThemeTokens::LOGO_HEIGHT_MAX.'"');
});

it('refuses 33 with the sentence the field already showed', function (): void {
    $admin = anAdmin();

    $component = Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.radius', 33)
        ->call('save')
        ->assertHasFormErrors(['radius']);

    expect($component->errors()->get('data.radius'))->toBe([__('panel.shape.radius_bounds')]);
});

it('refuses a logo height under its minimum with the same sentence, not a second one', function (): void {
    $admin = anAdmin();

    $component = Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.logo_height', ThemeTokens::LOGO_HEIGHT_MIN - 1)
        ->call('save')
        ->assertHasFormErrors(['logo_height']);

    expect($component->errors()->get('data.logo_height'))->toBe([__('panel.brand.logo_height_bounds')]);
});

it('lets the page word the refusal, not the browser’s own bubble', function (): void {
    // min and max bound the stepper, but a browser also validates them on submit and
    // speaks its own sentence about it. The form says otherwise, so the sentence the
    // admin reads is the one the field already showed.
    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/appearance')
        ->assertOk()
        ->assertSee('novalidate="novalidate" id="form"', false);
});

it('keeps the saved rounding when a refused value arrives', function (): void {
    $admin = anAdmin();

    Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.radius', 12)
        ->call('save')
        ->assertHasNoFormErrors();

    Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.radius', 33)
        ->call('save')
        ->assertHasFormErrors(['radius']);

    // A refusal that half-wrote would be worse than a stale page: the panel still takes
    // its radius from the last value that was allowed.
    $this->get('/')->assertOk()->assertSee('--vakproef-radius: 12px', false);
    $this->actingAs($admin, 'admin')->get('/admin')->assertOk()->assertSee('--vakproef-radius: 12px', false);
});

it('says the shared brand colours are the base, above the per-mode tabs', function (): void {
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin/appearance')->assertOk()->getContent();

    $shared = strpos($html, __('panel.colours.shared'));
    $perMode = strpos($html, __('panel.colours.surfaces'));

    expect($shared)->toBeInt()
        ->and($perMode)->toBeInt()
        // Read top to bottom: the base first, then what a mode changes of it.
        ->and((int) $shared)->toBeLessThan((int) $perMode)
        ->and($html)->toContain(__('panel.colours.shared_help'));
});

it('carries every panel key in both locales', function (): void {
    /** @var array<string, mixed> $dutch */
    $dutch = require lang_path('nl/panel.php');
    /** @var array<string, mixed> $english */
    $english = require lang_path('en/panel.php');

    // A missing key is a bug, not a fallback: a page that shows "panel.shape.radius_bounds"
    // is a page whose admin cannot read the sentence that explains the field.
    expect(array_keys($english))->toEqualCanonicalizing(array_keys($dutch))
        ->and($dutch)->toHaveKeys(['shape.radius_bounds', 'brand.logo_height_bounds'])
        ->and($english)->toHaveKeys(['shape.radius_bounds', 'brand.logo_height_bounds'])
        // Same sentence in both: the refusal is the hint, in whichever language is on.
        ->and($english['shape.radius_bounds'])->toBe(__('panel.shape.radius_bounds', [], 'en'))
        ->and($dutch['shape.radius_bounds'])->toBe(__('panel.shape.radius_bounds', [], 'nl'));
});
