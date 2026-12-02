<?php

declare(strict_types=1);
use App\Models\User;

/*
 * The panel is one more caller of the write path, and it is guarded like one: no
 * session, no panel. There is no registration and no password reset mail, so the
 * only way in is the console command that created the account (ADR-0004).
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyCatalogSchema();
    emptyEnrollmentSchema();
});

it('redirects a guest from the panel to the login page', function (): void {
    $this->get('/admin')->assertRedirect('/admin/login');
});

it('answers the login page', function (): void {
    $this->get('/admin/login')->assertOk();
});

it('shows the panel to an admin, with the brand of this instance', function (): void {
    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin')
        ->assertOk()
        ->assertSee(config('instance.brand'));
});

it('keeps the admin guard separate from the learner session', function (): void {
    $learner = User::factory()->create();

    $this->actingAs($learner)
        ->get('/admin')
        ->assertRedirect('/admin/login');
});

it('lists the four resources in the navigation', function (): void {
    $admin = anAdmin();

    foreach (['courses', 'enrollments', 'outbox', 'translations'] as $resource) {
        $this->actingAs($admin, 'admin')
            ->get('/admin/'.$resource)
            ->assertOk();
    }
});

it('has no page to create a translation key', function (): void {
    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/translations/create')
        ->assertNotFound();
});
