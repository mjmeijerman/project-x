<?php

declare(strict_types=1);

use Credentia\Shared\Infrastructure\Http\VisitorPreferences;

/*
 * The language switch: visible in the shell, remembered for that visitor, and it
 * changes copy. Dutch is what a Dutch instance starts in; English is one click away.
 */

beforeEach(function (): void {
    emptySharedSchema();
});

it('renders the switch itself, in both languages', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('/preferences/locale', false)
        ->assertSee('value="nl"', false)
        ->assertSee('value="en"', false)
        ->assertSee(__('app.language'));
});

it('says what the instance says in its own language by default', function (): void {
    $this->get('/')
        ->assertSee('Trainings- en certificeringsplatform voor de zorg.')
        ->assertDontSee('Training and certification platform for healthcare.');
});

it('changes the copy when the visitor picks English', function (): void {
    $this->withCookie(VisitorPreferences::LOCALE_COOKIE, 'en')
        ->get('/')
        ->assertSee('Training and certification platform for healthcare.')
        ->assertDontSee('Trainings- en certificeringsplatform voor de zorg.');
});

it('remembers the choice across a reload', function (): void {
    $this->withCookie(VisitorPreferences::LOCALE_COOKIE, 'en')->get('/')
        ->assertSee('Training and certification platform for healthcare.');

    // A second request, as a reload: nothing in the session, only the cookie.
    $this->withCookie(VisitorPreferences::LOCALE_COOKIE, 'en')->get('/')
        ->assertSee('Training and certification platform for healthcare.');
});

it('stores the choice in a cookie and a session', function (): void {
    $this->post('/preferences/locale', ['locale' => 'en'])
        ->assertRedirect()
        ->assertCookie(VisitorPreferences::LOCALE_COOKIE, 'en');

    expect(session(VisitorPreferences::LOCALE_SESSION))->toBe('en');
});

it('refuses a locale the instance does not ship', function (): void {
    $this->post('/preferences/locale', ['locale' => 'de'])
        ->assertStatus(422)
        ->assertSessionMissing(VisitorPreferences::LOCALE_SESSION);
});

it('leaves the panel in the admin language, whatever the visitor chose', function (): void {
    // Filament keeps its own locale; the learner's cookie is not an admin's preference.
    $this->withCookie(VisitorPreferences::LOCALE_COOKIE, 'en')
        ->actingAs(anAdmin(), 'admin')
        ->get('/admin')
        ->assertOk()
        ->assertSee('Dashboard')
        ->assertDontSee('Training and certification platform for healthcare.');
});
