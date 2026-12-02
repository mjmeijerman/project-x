<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Shared\Domain\Theme\Palette;
use Vakproef\Shared\Infrastructure\Http\VisitorPreferences;

/*
 * The palette on the public shell: light by default, the operating system's choice
 * until the visitor makes one, and the visitor's own choice from then on — on the
 * landing page and on the certificate, because a page that cannot be read in dark mode
 * is a page an employer closes.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyCertificationSchema();

    DB::connection('certification')->table('certificates')->insert([
        'id' => uuid(500)->toString(),
        'number' => 'CERT-2026-000123',
        'learner_id' => uuid(2)->toString(),
        'learner_name' => 'Anna de Vries',
        'course_id' => uuid(3)->toString(),
        'course_title' => 'Basic life support',
        'issued_at' => '2026-02-01 10:00:00',
        'revoked_at' => null,
        'revoke_reason' => null,
    ]);
});

it('renders both palettes in the shell', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('--vakproef-bg: '.Palette::forMode('light')['background'], false)
        ->assertSee(":root[data-theme='dark']", false)
        ->assertSee('--vakproef-bg: '.Palette::forMode('dark')['background'], false);
});

it('follows the operating system while the visitor has not chosen', function (): void {
    $this->get('/')
        ->assertOk()
        // The media query is the default, and it never overrules an explicit choice.
        ->assertSee('prefers-color-scheme: dark', false)
        ->assertSee(":root:not([data-theme='light'])", false)
        ->assertDontSee('data-theme="light"', false);
});

it('uses the palette the visitor chose, on the server, before the first paint', function (): void {
    $this->withCookie(VisitorPreferences::THEME_COOKIE, 'dark')
        ->get('/')
        ->assertOk()
        ->assertSee('data-theme="dark"', false);
});

it('stores the visitor choice in a cookie', function (): void {
    $this->post('/preferences/theme', ['mode' => 'dark'])
        ->assertRedirect()
        ->assertCookie(VisitorPreferences::THEME_COOKIE, 'dark');
});

it('refuses a mode that is not one of the two palettes', function (): void {
    $this->post('/preferences/theme', ['mode' => 'sepia'])->assertStatus(422);
});

it('keeps the certificate readable in dark mode and printable in light', function (): void {
    $this->withCookie(VisitorPreferences::THEME_COOKIE, 'dark')
        ->get('/certificates/CERT-2026-000123')
        ->assertOk()
        ->assertSee('data-theme="dark"', false)
        // Our dark palette is what the page uses ...
        ->assertSee('--vakproef-bg: '.Palette::forMode('dark')['background'], false)
        // ... and printing always uses the light one, because paper is light.
        ->assertSee('@media print', false)
        ->assertSee('--vakproef-bg: '.Palette::forMode('light')['background'], false)
        ->assertSee('--vakproef-text: '.Palette::forMode('light')['text'], false);
});
