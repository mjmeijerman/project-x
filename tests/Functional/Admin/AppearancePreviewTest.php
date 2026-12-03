<?php

declare(strict_types=1);

use App\Filament\Pages\AppearanceSettings;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Livewire\Livewire;
use Vakproef\Shared\Domain\Theme\ThemeTokens;
use Vakproef\Shared\Infrastructure\Appearance\AppearanceRecord;
use Vakproef\Shared\Infrastructure\Appearance\SharedOutboxMessageRecord;

/*
 * The preview, pinned three ways: it renders the real shell, it changes on a live edit
 * without writing anything, and light stays light while dark stays dark - in the panel
 * and in the stylesheet the public pages get after Save.
 *
 * The measure of the pull request is the number of tokens that render differently in
 * the two previews; a test that only counts a page as "not 500" would not notice a
 * preview that renders the same colours twice.
 */

beforeEach(function (): void {
    emptySharedSchema();
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

it('previews the real shell in the draft, and writes nothing until Save', function (): void {
    Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        ->assertSee('id="appearance-preview"', false)
        // The same components the site uses, not a mock-up: the top bar, a course card, a
        // button, an alert and a form field all come from x-shell.*.
        ->assertSee('Vakproef')
        ->assertSee(__('trainee.courses.title'))
        ->set('data.light.background', '#fdf6e3')
        // Live, in the same request as the typing.
        ->assertSee('--vakproef-bg: #fdf6e3', false);

    // Nothing was written: no row, no event, no outbox message. A draft that silently
    // saved would be worse than an ugly one.
    expect(AppearanceRecord::query()->count())->toBe(0)
        ->and(SharedOutboxMessageRecord::query()->count())->toBe(0);
});

it('shows dark tokens in the dark preview and light tokens in the light one', function (): void {
    $page = Livewire::actingAs(anAdmin(), 'admin')->test(AppearanceSettings::class)
        ->set('data.light.background', '#fdf6e3')
        ->set('data.dark.background', '#101010');

    $html = (string) $page->html();

    // Both drafts are in the page at once, each under its own scoped block, which is
    // what lets an admin switch the mode tab and see a different page.
    expect($html)->toContain('--vakproef-bg: #fdf6e3')
        ->and($html)->toContain('--vakproef-bg: #101010')
        ->and($html)->toContain("#appearance-preview[data-theme='dark']")
        ->and($html)->toContain('data-theme="dark"');
});

it('saves both modes and renders each mode from its own block', function (): void {
    $admin = anAdmin();

    Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.light.background', '#111111')
        ->set('data.dark.background', '#222222')
        ->set('data.light.text', '#f8f8f8')
        ->set('data.dark.text', '#0e0e0e')
        ->call('save')
        ->assertHasNoFormErrors();

    /** @var AppearanceRecord $row */
    $row = AppearanceRecord::query()->firstOrFail();

    $perMode = $row->per_mode ?? [];

    expect(Arr::get($perMode, 'light.background'))->toBe('#111111')
        ->and(Arr::get($perMode, 'dark.background'))->toBe('#222222');

    $html = (string) $this->get('/')->assertOk()->getContent();

    // The blocks are read apart, not "somewhere in the page": a token that leaks into
    // the wrong block is the defect this pins.
    preg_match('/:root \{(.+?)\}/s', $html, $light);
    preg_match("/:root\[data-theme='dark'\],\s*:root\.dark \{(.+?)\}/s", $html, $dark);

    expect($light[1] ?? '')->toContain('--vakproef-bg: #111111')
        ->and($light[1] ?? '')->toContain('--vakproef-text: #f8f8f8')
        ->and($light[1] ?? '')->not->toContain('#222222')
        ->and($dark[1] ?? '')->toContain('--vakproef-bg: #222222')
        ->and($dark[1] ?? '')->toContain('--vakproef-text: #0e0e0e')
        ->and($dark[1] ?? '')->not->toContain('#111111');
});

it('warns about a mode that fails contrast, and still lets it be saved', function (): void {
    $admin = anAdmin();

    Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        // Light text on a light background: 1.1:1, far under the 4.5:1 the shell needs.
        ->set('data.light.text', '#f1f5f9')
        ->assertSee(__('panel.contrast.warning_title'));

    Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.light.text', '#f1f5f9')
        ->call('save')
        ->assertHasNoFormErrors();

    // A warning is advice, not a gate: the instance's own house style wins.
    expect(AppearanceRecord::query()->count())->toBe(1);
});

it('brings a mode back to the shipped palette from the reset action, and saves only then', function (): void {
    $page = Livewire::actingAs(anAdmin(), 'admin')->test(AppearanceSettings::class)
        ->set('data.light.background', '#333333')
        ->call('resetMode', 'light');

    expect((string) $page->html())->not->toContain('--vakproef-bg: #333333')
        ->and(AppearanceRecord::query()->count())->toBe(0);
});

it('copies a light token into dark as an explicit override', function (): void {
    $page = Livewire::actingAs(anAdmin(), 'admin')->test(AppearanceSettings::class)
        ->set('data.light.surface', '#fafafa')
        ->call('copyFromLight', 'surface')
        ->call('save')
        ->assertHasNoFormErrors();

    /** @var AppearanceRecord $row */
    $row = AppearanceRecord::query()->firstOrFail();

    expect(Arr::get($row->per_mode ?? [], 'dark.surface'))->toBe('#fafafa')
        ->and($page)->not->toBeNull();
});

it('exercises every colour token in the specimen, named in Dutch, with the draft value', function (): void {
    $page = Livewire::actingAs(anAdmin(), 'admin')->test(AppearanceSettings::class)
        ->set('data.light.primary', '#123456');

    $html = (string) $page->html();

    // The light specimen alone: the dark one sits after it in the same page, and a token
    // checked against the wrong mode would pass while showing the wrong colour.
    $light = explode('data-theme="dark"', $html)[0];

    // The twelve colour tokens, each with the custom property it lands in: the surface
    // token is called background and the property is --vakproef-bg.
    $tokens = [
        ...array_map(fn (string $token): array => [$token, $token], ThemeTokens::BRAND_COLOURS),
        ['on-primary', 'on-primary'],
        ['background', 'bg'],
        ...array_map(fn (string $token): array => [$token, $token], array_values(array_diff(ThemeTokens::SURFACE_TOKENS, ['background']))),
    ];

    // A token added to the palette without a swatch would leave the sheet lying about how
    // many colours an instance has.
    expect(count($tokens))->toBe(count(ThemeTokens::BRAND_COLOURS) + 1 + count(ThemeTokens::SURFACE_TOKENS))
        ->and(substr_count($light, 'class="specimen-swatch"'))->toBe(count($tokens));

    // The swatch list alone: the shell stylesheet in the same HTML also carries
    // specimen-chip--* selectors, so a search over the whole page would pass on the CSS.
    $swatches = substr($light, (int) strpos($light, 'class="specimen-swatches"'));
    $swatches = substr($swatches, 0, (int) strpos($swatches, '</ul>'));

    foreach ($tokens as [$token, $property]) {
        expect($swatches)->toContain('specimen-chip specimen-chip--'.$property.'"')
            ->and($swatches)->toContain(__('panel.colour.'.$token))
            ->and($swatches)->toContain(__('panel.colour.'.$token.'_where'));
    }

    // The swatch shows the value in the form, not the saved one: typing a colour and
    // reading it back is the whole point of the sheet.
    expect($light)->toContain('#123456');

    // The shapes a person meets on the site, each labelled with the tokens it spends.
    foreach ([__('panel.specimen.header'), __('panel.specimen.card'), __('panel.specimen.buttons'), __('panel.specimen.link_and_table'), __('panel.specimen.states'), __('panel.specimen.field'), __('panel.specimen.rows'), __('panel.specimen.type')] as $section) {
        expect($light)->toContain($section);
    }

    // The three tones and the density are exercised, not only named.
    expect($light)->toContain('class="badge badge--warning"')
        ->and($light)->toContain('class="alert warning"')
        ->and($light)->toContain('class="lessons"');
});
