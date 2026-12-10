<?php

declare(strict_types=1);

use App\Filament\Pages\AppearanceSettings;
use App\Filament\Resources\TranslationResource\Pages\ListTranslations;
use Filament\Facades\Filament;
use Filament\Forms\Components\ColorPicker;
use Filament\Schemas\Components\Section;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Vakproef\Shared\Domain\Theme\Palette;
use Vakproef\Shared\Domain\Theme\ThemeTokens;
use Vakproef\Shared\Infrastructure\Appearance\SharedOutboxMessageRecord;
use Vakproef\Shared\Infrastructure\Translation\TranslationRecord;

/*
 * The appearance page is one page and one write path: it dispatches an intent event,
 * the aggregate records a fact event, and the fact lands in the shared outbox in the
 * same transaction. The page itself never writes the row.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Storage::fake('public');
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

it('is one page, and it says where it is', function (): void {
    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/appearance')
        ->assertOk()
        ->assertSee('Weergave')
        ->assertSee('Kleuren');
});

it('puts a saved colour into the shell and into the panel', function (): void {
    $admin = anAdmin();

    Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.primary', '#123456')
        ->call('save')
        ->assertHasNoFormErrors();

    // The end of the chain is visible in the html, not only in the database: the same
    // token set reaches the learner shell and the panel that saved it.
    $this->get('/')->assertOk()->assertSee('--vakproef-primary: #123456', false);
    $this->actingAs($admin, 'admin')->get('/admin')->assertOk()->assertSee('--vakproef-primary: #123456', false);
});

it('keeps the fact event in the shared outbox, in one transaction', function (): void {
    Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.accent', '#abcdef')
        ->call('save')
        ->assertHasNoFormErrors();

    /** @var SharedOutboxMessageRecord $message */
    $message = SharedOutboxMessageRecord::query()->where('event_name', 'appearance.changed')->firstOrFail();

    expect($message->status)->toBe(SharedOutboxMessageRecord::PENDING)
        ->and($message->payload['tokens']['accent'])->toBe('#abcdef');
});

it('refuses a colour that is not #rrggbb and keeps the previous one', function (): void {
    $admin = anAdmin();

    Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.primary', '#0a7c4a')
        ->call('save')
        ->assertHasNoFormErrors();

    Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.primary', '#zzzzzz')
        ->call('save')
        ->assertHasFormErrors(['primary']);

    $this->get('/')->assertOk()->assertSee('--vakproef-primary: #0a7c4a', false);
});

it('crops an upload to the bar ratio, stores every rendition, and serves the display one', function (): void {
    Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        // 2:1 in, 4:1 out: the server centre-crops so a logo can never stretch the bar,
        // which is the same rule the browser-side cropper offers to do by hand.
        ->set('data.logo', UploadedFile::fake()->image('logo.png', 800, 600))
        ->call('save')
        ->assertHasNoFormErrors();

    $files = Storage::disk('public')->allFiles('brand/vakproef1');

    // Five bar renditions at 4:1 and three square ones for the tab and the home screen:
    // a 4:1 logo squeezed into a square was the other defect this change fixes.
    expect($files)->toHaveCount(8);

    $heights = [];

    foreach ($files as $file) {
        if (str_starts_with((string) basename($file), 'icon-')) {
            continue;
        }

        $size = getimagesize(Storage::disk('public')->path($file));

        expect($size)->not->toBeFalse();

        $heights[] = is_array($size) ? $size[1] : 0;

        // Every bar rendition is 4:1: the stored shape is the shape the bar renders.
        expect(is_array($size) ? $size[0] : 0)->toBe((is_array($size) ? $size[1] : 0) * 4);
    }

    sort($heights);

    expect($heights)->toBe([32, 64, 96, 128, 180]);

    // The 128px rendition is the one the shell renders, so a saved logo shows up in the
    // same request rather than after a restart.
    $this->get('/')->assertOk()->assertSee('logo-128.png', false);
});

it('stores square icon renditions that keep the logo unstretched', function (): void {
    // A 4:1 wordmark in a 4:1 crop, on a brand colour that is not the logo's own colour, so
    // the pixels the padding occupies are distinguishable from the pixels the logo does.
    Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.primary', '#123456')
        ->set('data.logo', UploadedFile::fake()->image('logo.png', 800, 200))
        ->call('save')
        ->assertHasNoFormErrors();

    $padding = (0x12 << 16) | (0x34 << 8) | 0x56;

    $icons = array_values(array_filter(
        Storage::disk('public')->allFiles('brand/vakproef1'),
        static fn (string $file): bool => str_starts_with((string) basename($file), 'icon-'),
    ));

    expect($icons)->toHaveCount(3);

    foreach ($icons as $icon) {
        $path = Storage::disk('public')->path($icon);
        $size = getimagesize($path);

        if ($size === false) {
            throw new RuntimeException('The icon is not an image: '.$icon);
        }

        // Square, at the sizes the tab and the home screen ask for.
        expect($size[0])->toBe($size[1])
            ->and(array_search($size[0], [32, 96, 180], true))->not->toBeFalse();

        $decoded = imagecreatefrompng($path);

        if ($decoded === false) {
            throw new RuntimeException('The icon cannot be decoded: '.$icon);
        }

        // The field is the configured brand colour, not a white box.
        expect(imagecolorat($decoded, 0, 0))->toBe($padding);

        // The logo is *contained*, not stretched: measure the box of pixels that differ
        // from that field and check it still has the 4:1 shape of the source.
        $left = $size[0];
        $right = -1;
        $top = $size[1];
        $bottom = -1;

        for ($x = 0; $x < $size[0]; $x++) {
            for ($y = 0; $y < $size[1]; $y++) {
                if (imagecolorat($decoded, $x, $y) === $padding) {
                    continue;
                }

                $left = min($left, $x);
                $right = max($right, $x);
                $top = min($top, $y);
                $bottom = max($bottom, $y);
            }
        }

        expect($right)->toBeGreaterThan($left);

        $width = $right - $left + 1;
        $height = $bottom - $top + 1;

        // Within a pixel of resampling, the logo inside the square is still 4:1.
        expect(abs(($width / $height) - 4))->toBeLessThan(0.2 + (2 / $height));

        // Centred, so the padding is the same on both sides.
        expect(abs($left - ($size[0] - 1 - $right)))->toBeLessThanOrEqual(1);

        imagedestroy($decoded);
    }

    // The shell asks for the square icon, and so does the panel's favicon.
    $this->get('/')->assertOk()->assertSee('icon-32.png', false);
});

it('deletes the logo and brings the shipped one back', function (): void {
    $admin = anAdmin();

    Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.logo', UploadedFile::fake()->image('logo.png', 400, 200))
        ->call('save')
        ->assertHasNoFormErrors();

    Livewire::actingAs($admin, 'admin')
        ->test(AppearanceSettings::class)
        ->call('removeLogo');

    expect(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe([]);

    $this->get('/')->assertOk()->assertDontSee('logo-128.png', false);
});

it('refuses an SVG logo', function (): void {
    Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.logo', UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'))
        ->call('save')
        ->assertHasErrors();

    expect(Storage::disk('public')->allFiles('brand/vakproef1'))->toBe([]);
});

it('keeps the panel and the shell on the same palettes', function (): void {
    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin')
        ->assertOk()
        ->assertSee('--vakproef-bg: '.Palette::forMode('light')['background'], false)
        ->assertSee('--vakproef-bg: '.Palette::forMode('dark')['background'], false);
});

it('lists translations without a sync step, right after the table is emptied', function (): void {
    $admin = anAdmin();

    expect(TranslationRecord::query()->count())->toBe(0);

    Livewire::actingAs($admin, 'admin')
        ->test(ListTranslations::class)
        ->searchTable('enrollment.title')
        ->assertSee('enrollment.title')
        ->assertSee('Inschrijvingen');
});

it('names every colour in Dutch, and no custom property reaches the page', function (): void {
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin/appearance')->assertOk()->getContent();

    // The stylesheet, the inline style attributes and the cropper script name the custom
    // properties - they have to. What a person reads is text, so the rule is about text.
    $visible = (string) preg_replace(
        ['/<style\b.*?<\/style>/is', '/<script\b.*?<\/script>/is', '/\sstyle="[^"]*"/i'],
        '',
        $html,
    );

    expect($visible)->not->toContain('--vakproef-');

    foreach ([...ThemeTokens::BRAND_COLOURS, ...ThemeTokens::SURFACE_TOKENS, 'on-primary'] as $token) {
        expect($visible)->toContain(__('panel.colour.'.$token))
            ->and($visible)->toContain(__('panel.colour.'.$token.'_where'));
    }
});

it('renders the shared brand colours once, and each mode override in its own section', function (): void {
    /** @var Testable<AppearanceSettings> $page */
    $page = Livewire::actingAs(anAdmin(), 'admin')->test(AppearanceSettings::class);

    // Flat, not top level: the fields live under sections and inside the mode tabs.
    $paths = [];

    foreach ($page->instance()->form->getFlatComponents(true) as $field) {
        $path = $field instanceof ColorPicker ? $field->getStatePath() : null;

        if ($path !== null) {
            $paths[] = $path;
        }
    }

    $counted = array_count_values($paths);

    // Six shared brand colours plus, per mode, five surfaces and six overrides: no field
    // exists twice, which is the bug that made the page say "Merkkleuren" three times.
    expect($paths)->toHaveCount(6 + 2 * (count(ThemeTokens::SURFACE_TOKENS) + count(ThemeTokens::BRAND_COLOURS)));

    foreach (ThemeTokens::BRAND_COLOURS as $token) {
        expect($counted['data.'.$token] ?? 0)->toBe(1);
    }

    foreach (ThemeTokens::MODES as $mode) {
        foreach ([...ThemeTokens::SURFACE_TOKENS, ...ThemeTokens::BRAND_COLOURS] as $token) {
            expect($counted['data.'.$mode.'.'.$token] ?? 0)->toBe(1);
        }
    }

    // And on the page: one shared section at the top level, one marked override per mode.
    $html = (string) $page->html();

    expect(substr_count($html, __('panel.colours.shared')))->toBe(1)
        ->and(substr_count($html, __('panel.colours.override')))->toBe(2)
        ->and(substr_count($html, __('panel.colours.surfaces')))->toBe(2);
});

it('renders each density as its own spacing, in the panel and on the site', function (): void {
    $admin = anAdmin();
    $spacings = [];

    foreach (ThemeTokens::DENSITIES as $density) {
        Livewire::actingAs($admin, 'admin')
            ->test(AppearanceSettings::class)
            ->set('data.density', $density)
            ->call('save')
            ->assertHasNoFormErrors();

        $panel = (string) $this->actingAs($admin, 'admin')->get('/admin/appearance')->assertOk()->getContent();

        expect($panel)->toContain('--vakproef-density-row: '.ThemeTokens::DENSITY_SPACING[$density]['row'])
            ->and($panel)->toContain('--vakproef-density-section: '.ThemeTokens::DENSITY_SPACING[$density]['section'])
            // The rule that spends it, on a Filament table row.
            ->and($panel)->toContain('padding-block: var(--vakproef-density-row)');

        // The shell spends it too: a row's padding and the gap between two blocks.
        $this->get('/')->assertOk()->assertSee('var(--vakproef-density-row)', false);

        $spacings[$density] = ThemeTokens::DENSITY_SPACING[$density]['row'].'/'.ThemeTokens::DENSITY_SPACING[$density]['section'];
    }

    expect(array_unique($spacings))->toHaveCount(3);
});

it('reads merk, merkkleuren, per mode, vorm, huidig logo - in that order', function (): void {
    $html = $this->actingAs(anAdmin(), 'admin')->get('/admin/appearance')->assertOk()->getContent() ?: '';

    // Top to bottom, as an admin reads it. The shared colours are the base each mode's
    // override is derived from, so they may not sit under the tallest block on the page:
    // before this test they were rendered after both mode tabs and their specimen sheets,
    // which is why the field everybody reaches for first was the last one to be seen.
    $labels = [
        __('panel.brand.title'),
        __('panel.colours.title'),
        __('panel.colours.shared'),
        __('panel.mode.light'),
        __('panel.shape.title'),
        __('panel.brand.current_logo'),
    ];

    $position = 0;

    foreach ($labels as $label) {
        $found = mb_strpos($html, $label, $position);

        expect($found)->not->toBeFalse(sprintf('"%s" is not on the page from %d on', $label, $position));

        $position = (int) $found;
    }
});
