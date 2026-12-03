<?php

declare(strict_types=1);

use App\Filament\Resources\TranslationResource;
use App\Filament\Resources\TranslationResource\Pages\ListTranslations;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Artisan;
use Livewire\Livewire;
use Vakproef\Shared\Infrastructure\Translation\TranslationRecord;

/*
 * The admin changes a value, never a key: the list comes from the lang files, the
 * override changes what the page says, and clearing it brings the shipped copy back.
 */

beforeEach(function (): void {
    emptySharedSchema();
    expect(Artisan::call('vakproef:translations:sync'))->toBe(0);
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

it('lists the keys the lang files ship, with their Dutch value', function (): void {
    $admin = anAdmin();

    $this->actingAs($admin, 'admin')
        ->get('/admin/translations')
        ->assertOk();

    // The list is paginated and the catalogue is longer than a page, so the key is
    // found the way the admin finds it: by searching for it.
    Livewire::actingAs($admin, 'admin')
        ->test(ListTranslations::class)
        ->searchTable('enrollment.title')
        ->assertSee('enrollment.title')
        ->assertSee('Inschrijvingen');
});

it('overrides one label and the page uses it', function (): void {
    $record = TranslationRecord::query()->where('locale', 'nl')->where('key', 'enrollment.title')->firstOrFail();

    Livewire::actingAs(anAdmin(), 'admin')
        ->test(ListTranslations::class)
        ->callAction(TestAction::make('override')->table($record), data: ['value' => 'Cursisten'])
        ->assertHasNoActionErrors();

    expect(TranslationRecord::query()->where('locale', 'nl')->where('key', 'enrollment.title')->value('value'))->toBe('Cursisten')
        ->and(__('enrollment.title'))->toBe('Cursisten');
});

it('brings the shipped value back when the override is cleared', function (): void {
    $admin = anAdmin();
    $record = TranslationRecord::query()->where('locale', 'nl')->where('key', 'enrollment.title')->firstOrFail();

    Livewire::actingAs($admin, 'admin')
        ->test(ListTranslations::class)
        ->callAction(TestAction::make('override')->table($record), data: ['value' => 'Cursisten'])
        ->assertHasNoActionErrors();

    Livewire::actingAs($admin, 'admin')
        ->test(ListTranslations::class)
        ->callAction(TestAction::make('override')->table($record), data: ['value' => ''])
        ->assertHasNoActionErrors();

    expect(__('enrollment.title'))->toBe('Inschrijvingen');
});

it('cannot create a translation key from the panel', function (): void {
    expect(TranslationResource::canCreate())->toBeFalse();
});
