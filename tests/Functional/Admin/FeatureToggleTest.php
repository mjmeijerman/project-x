<?php

declare(strict_types=1);

use App\Filament\Pages\FeatureSettings;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Vakproef\Shared\Domain\Feature\Feature;
use Vakproef\Shared\Domain\Feature\FeatureRepository;

/*
 * /admin/features is the page that turns things on and off, and the two things it can
 * turn off answer 404 while they are off - not a hidden link, not a greyed-out button.
 */

beforeEach(function (): void {
    emptySharedSchema();

    Filament::setCurrentPanel('admin');
    Livewire::actingAs(anAdmin(), 'admin');
});

/**
 * Turn a feature through the page, the way an admin does: one row, its own save.
 */
function toggleFeature(string $key, bool $enabled): void
{
    Livewire::test(FeatureSettings::class)
        ->callAction(TestAction::make('toggle')->table($key), data: ['enabled' => $enabled])
        ->assertHasNoActionErrors();
}

it('lists every feature with its state and what a fresh instance does', function (): void {
    $this->get('/admin/features')
        ->assertOk()
        ->assertSee(__('panel.features.appearance.label'))
        ->assertSee(__('panel.features.translations.label'))
        ->assertSee(__('panel.features.on'));
});

it('turns the appearance page off, so its route answers 404', function (): void {
    $this->get('/admin/appearance')->assertOk();

    toggleFeature('appearance', false);

    expect((bool) DB::connection('shared')->table('features')->where('key', 'appearance')->value('enabled'))->toBeFalse();

    $this->get('/admin/appearance')->assertNotFound();
    $this->get('/admin/features')->assertOk();
});

it('turns the translations list off, so its route answers 404', function (): void {
    toggleFeature('translations', false);

    $this->get('/admin/translations')->assertNotFound();
});

it('turns a feature back on and the page returns', function (): void {
    toggleFeature('appearance', false);
    toggleFeature('appearance', true);

    expect(app(FeatureRepository::class)->isEnabled(Feature::Appearance))->toBeTrue();

    $this->get('/admin/appearance')->assertOk();
});
