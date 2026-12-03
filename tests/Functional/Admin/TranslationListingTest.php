<?php

declare(strict_types=1);

use App\Filament\Resources\TranslationResource\Pages\ListTranslations;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Vakproef\Shared\Application\Translation\ShippedTranslations;
use Vakproef\Shared\Domain\Translation\Locale;
use Vakproef\Shared\Domain\Translation\TranslationKey;
use Vakproef\Shared\Infrastructure\Translation\TranslationOverrideWriter;
use Vakproef\Shared\Infrastructure\Translation\TranslationRecord;

/*
 * The list of shipped keys, on a table nobody has synced: the admin sees every key the
 * lang files ship, the value in the file, and their own override next to it. Search
 * reaches both the key and the text, because the text is what an admin remembers.
 */

beforeEach(function (): void {
    emptySharedSchema();
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

it('fills the table from the lang files with no sync step', function (): void {
    expect(TranslationRecord::query()->count())->toBe(0);

    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/translations')
        ->assertOk();

    // Every shipped key has a row now, in both locales.
    $shipped = app(ShippedTranslations::class)->all();

    expect(TranslationRecord::query()->where('locale', 'nl')->count())->toBe(count($shipped['nl']))
        ->and(TranslationRecord::query()->where('locale', 'en')->count())->toBe(count($shipped['en']));
});

it('searches the shipped text, not only the key', function (): void {
    // "Inschrijvingen" is the value in lang/nl/enrollment.php; the key says nothing.
    Livewire::actingAs(anAdmin(), 'admin')
        ->test(ListTranslations::class)
        ->searchTable('Inschrijvingen')
        ->assertSee('enrollment.title')
        ->assertDontSee('app.tagline');
});

it('filters by locale', function (): void {
    Livewire::actingAs(anAdmin(), 'admin')
        ->test(ListTranslations::class)
        ->filterTable('locale', 'en')
        ->searchTable('enrollment.title')
        ->assertSee('enrollment.title')
        // The Dutch value is not on an English row.
        ->assertDontSee('Inschrijvingen');
});

it('shows only the overrides when the toggle is on', function (): void {
    $admin = anAdmin();

    // Open the page once, so the rows exist (that is the point of the page), then have
    // an admin change one value the way the panel does.
    $this->actingAs($admin, 'admin')->get('/admin/translations')->assertOk();

    app(TranslationOverrideWriter::class)->set(
        Locale::fromString('nl'),
        TranslationKey::fromString('enrollment.title'),
        'Cursisten',
    );

    expect(TranslationRecord::query()->whereNotNull('value')->count())->toBe(1);

    Livewire::actingAs($admin, 'admin')
        ->test(ListTranslations::class)
        ->filterTable('overridden')
        ->assertCountTableRecords(1)
        ->assertSee('enrollment.title')
        ->assertSee('Cursisten');
});
