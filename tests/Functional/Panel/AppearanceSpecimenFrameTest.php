<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Event\AppearanceChangeRequested;
use Vakproef\Shared\Domain\Event\FeatureToggleRequested;
use Vakproef\Shared\Domain\Feature\Feature;
use Vakproef\Shared\Domain\Id;
use Vakproef\Shared\Domain\Instance\Instance;
use Vakproef\Shared\Domain\Theme\ThemeTokens;

/*
 * The specimen's own document.
 *
 * The preview used to be markup inside the settings page, so Filament's preflight, font
 * stack and `:root` variables painted a shell they do not own, the shell's `.vp` rules
 * painted the panel around the block, and the "phone" an admin judged was the width of
 * their own window. `GET /beheerder/weergave-voorbeeld` is the document that fixes all
 * three: it renders the shell's components and stylesheet and nothing else, and the
 * settings page embeds it in a frame at 375 and at 1280.
 *
 * What cannot be read out of a response is that the frame gets the *draft* from a live
 * update without a save; that is `tests/e2e/appearance-live.spec.ts`.
 */

beforeEach(function (): void {
    emptySharedSchema();
    Storage::fake('public');
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

/**
 * Saves the shipped appearance with one change, the way the panel's Save button does.
 *
 * @param  array<string, mixed>  $overrides
 */
function saveSpecimenAppearance(array $overrides = []): void
{
    $instance = app(Instance::class);

    app(EventDispatcher::class)->dispatch(new AppearanceChangeRequested(
        Id::generate(),
        new DateTimeImmutable('now'),
        $instance->slug,
        ThemeTokens::fromArray(array_merge(config('theme'), ['instance' => $instance->slug], $overrides)),
    ));
}

it('is the admin\'s document, not the public one', function (): void {
    $this->assertGuest('admin')
        ->get('/beheerder/weergave-voorbeeld')
        ->assertRedirect();
});

it('renders the shell and nothing of the panel around it', function (): void {
    $html = (string) $this->actingAs(anAdmin(), 'admin')
        ->get('/beheerder/weergave-voorbeeld')
        ->assertOk()
        ->getContent();

    // A document, in its own right: the shell's components and its one stylesheet, with no
    // panel chrome, no panel token block and no Livewire in it to be re-rendered by a page
    // it is not part of.
    expect($html)->toStartWith('<!DOCTYPE html>')
        ->and($html)->toContain('id="appearance-preview"')
        ->and($html)->toContain('--vakproef-primary')
        ->and($html)->toContain(__('trainee.courses.title'))
        ->and($html)->not->toContain('fi-sidebar')
        ->and($html)->not->toContain('vakproef-panel-tokens')
        ->and($html)->not->toContain('wire:snapshot');
});

it('renders the tokens the instance was saved with, in the mode it was asked for', function (): void {
    saveSpecimenAppearance(['per_mode' => ['light' => ['background' => '#fdf6e3', 'text' => '#111111']]]);

    $admin = anAdmin();

    $light = (string) $this->actingAs($admin, 'admin')
        ->get('/beheerder/weergave-voorbeeld?mode=light')
        ->assertOk()
        ->getContent();

    expect($light)->toContain('--vakproef-bg: #fdf6e3')
        ->and($light)->toContain('--vakproef-text: #111111')
        ->and($light)->toContain('data-theme="light"');

    // The same document in dark: the token block carries both modes, and the frame shows
    // the half the tab is about - not the palette of the admin's own screen.
    $dark = (string) $this->actingAs($admin, 'admin')
        ->get('/beheerder/weergave-voorbeeld?mode=dark')
        ->assertOk()
        ->getContent();

    expect($dark)->toContain('data-theme="dark"')
        ->and($dark)->toContain("#appearance-preview[data-theme='dark']");
});

it('is not there when the appearance feature is off', function (): void {
    app(EventDispatcher::class)->dispatch(new FeatureToggleRequested(
        Id::generate(),
        new DateTimeImmutable('now'),
        Feature::Appearance,
        false,
    ));

    $this->actingAs(anAdmin(), 'admin')
        ->get('/beheerder/weergave-voorbeeld')
        ->assertNotFound();
});
