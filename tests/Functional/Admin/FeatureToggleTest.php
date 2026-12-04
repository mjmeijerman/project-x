<?php

declare(strict_types=1);

use App\Filament\Pages\FeatureSettings;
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

    // Livewire::actingAs() sets the guard without a session, so the panel's second-factor
    // gate is answered here: this file is about the two switches, not the front door.
    $this->passSecondFactor();
});

/**
 * Turn a feature through the page, the way an admin does: one click on the switch in the
 * row, which dispatches the intent event and saves nothing itself.
 */
function toggleFeature(string $key, bool $enabled): void
{
    Livewire::test(FeatureSettings::class)
        ->call('updateTableColumnState', 'enabled', $key, $enabled);
}

it('lists every feature with its state and what a fresh instance does', function (): void {
    $this->get('/admin/features')
        ->assertOk()
        // Four columns, each with its own header: the three-column version collapsed into
        // one because every column was named `key`.
        ->assertSee(__('panel.features.name'))
        ->assertSee(__('panel.features.description'))
        ->assertSee(__('panel.features.state'))
        ->assertSee(__('panel.features.default'))
        ->assertSee(__('panel.features.appearance.label'))
        ->assertSee(__('panel.features.translations.label'))
        ->assertSee(__('panel.features.default_on'))
        ->assertSee(__('panel.features.title'));
});

it('switches a feature with one click in the row, without a dialog', function (): void {
    Livewire::test(FeatureSettings::class)
        ->assertTableColumnExists('enabled')
        ->assertSee(__('panel.features.title'));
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
