<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Filament\Navigation\NavigationManager;

/*
 * The panel's language, per admin.
 *
 * The public shell has had a switch for a while; the panel had Dutch strings typed into
 * the page and Filament's own vendor translations, so an English-speaking admin read a
 * half-translated interface and could do nothing about it. The language is stored on the
 * admin's account, not in a cookie: two admins on one instance may read two languages,
 * and a cookie belongs to the browser rather than to a person.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyTraineeSchema();
    Filament::setCurrentPanel('admin');
});

it('remembers the language of the admin who chose it, and shows the panel in it', function (): void {
    $admin = anAdmin();
    $other = anAdmin('tweede@example.com');

    $this->actingAs($admin, 'admin')
        ->get('/admin/appearance')
        ->assertOk()
        ->assertSee('Weergave')
        ->assertSee('Opslaan');

    $this->actingAs($admin, 'admin')
        ->from('/admin/appearance')
        ->post('/admin/locale', ['locale' => 'en'])
        ->assertRedirect('/admin/appearance');

    expect($admin->refresh()->language())->toBe('en')
        // The other admin did not change language because a colleague did.
        ->and($other->refresh()->language())->toBeNull();

    // Filament resolves its navigation once per container, and Laravel's test client
    // keeps one container for the whole test where a real request gets a fresh one:
    // forgetting it here tests the switch, not the test harness.
    $this->app->forgetInstance(NavigationManager::class);

    $this->actingAs($admin, 'admin')
        ->get('/admin/appearance')
        ->assertOk()
        ->assertSee('Appearance')
        ->assertSee('Save')
        // Including the sidebar: a panel whose nav is one language behind its content is
        // the half-translated interface this replaces.
        ->assertDontSee('Weergave');

    // And back, so the switch is not one-way.
    $this->actingAs($admin, 'admin')
        ->post('/admin/locale', ['locale' => 'nl'])
        ->assertRedirect();

    $this->actingAs($admin, 'admin')
        ->get('/admin/appearance')
        ->assertOk()
        ->assertSee('Weergave');
});

it('refuses a language the instance does not ship', function (): void {
    $admin = anAdmin();

    $this->actingAs($admin, 'admin')
        ->post('/admin/locale', ['locale' => 'de'])
        ->assertStatus(422);

    expect($admin->refresh()->language())->toBeNull();
});

it('does not let a learner change an admin language, or an anonymous visitor', function (): void {
    $admin = anAdmin();

    // Neither of them is on the admin guard, so both are sent to the admin login rather
    // than being told anything about the account they do not have.
    $this->post('/admin/locale', ['locale' => 'en'])->assertRedirect();

    $this->actingAs(aTrainee(), 'trainee')
        ->post('/admin/locale', ['locale' => 'en'])
        ->assertRedirect();

    expect($admin->refresh()->language())->toBeNull();
});
