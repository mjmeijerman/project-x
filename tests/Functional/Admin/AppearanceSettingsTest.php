<?php

declare(strict_types=1);

use App\Filament\Pages\AppearanceSettings;
use App\Filament\Resources\TranslationResource\Pages\ListTranslations;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Vakproef\Shared\Domain\Theme\Palette;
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

    $files = Storage::disk('public')->allFiles('brand/demo');

    expect($files)->toHaveCount(5);

    $heights = [];

    foreach ($files as $file) {
        $size = getimagesize(Storage::disk('public')->path($file));

        expect($size)->not->toBeFalse();

        $heights[] = is_array($size) ? $size[1] : 0;

        // Every rendition is 4:1: the stored shape is the shape the bar renders.
        expect(is_array($size) ? $size[0] : 0)->toBe((is_array($size) ? $size[1] : 0) * 4);
    }

    sort($heights);

    expect($heights)->toBe([32, 64, 96, 128, 180]);

    // The 128px rendition is the one the shell renders, so a saved logo shows up in the
    // same request rather than after a restart.
    $this->get('/')->assertOk()->assertSee('logo-128.png', false);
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

    expect(Storage::disk('public')->allFiles('brand/demo'))->toBe([]);

    $this->get('/')->assertOk()->assertDontSee('logo-128.png', false);
});

it('refuses an SVG logo', function (): void {
    Livewire::actingAs(anAdmin(), 'admin')
        ->test(AppearanceSettings::class)
        ->set('data.logo', UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'))
        ->call('save')
        ->assertHasErrors();

    expect(Storage::disk('public')->allFiles('brand/demo'))->toBe([]);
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
