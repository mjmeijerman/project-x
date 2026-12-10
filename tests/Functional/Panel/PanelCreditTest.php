<?php

declare(strict_types=1);

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;

/*
 * The credit, in the panel - on the sign-in form and on a page behind it.
 *
 * One line, registered once as the panel's FOOTER render hook. What is pinned here is what
 * a hook can silently get wrong: it can be registered for a page that renders (the
 * dashboard) and not for the one that renders the login form, which is a different Filament
 * layout; and it can be a colour that stops at the light surface, because the panel is dark
 * half the time. The line itself is `x-shell.credit`, the same component and the same key
 * as every public footer, so its wording is pinned in FooterCreditTest and not twice.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptySharedSchema();

    Storage::fake('public');
    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

const PANEL_CREDIT_URL = 'https://markmeijerman.nl';

it('credits the builder on the panel’s sign-in form', function (): void {
    $html = (string) $this->get('/admin/login')->assertOk()->getContent();

    expect($html)->toContain(__('trainee.shell.credit', [], 'nl'))
        ->and($html)->toContain('href="'.PANEL_CREDIT_URL.'"')
        // One credit per page: the hook is registered once, not per layout.
        ->and(substr_count($html, 'href="'.PANEL_CREDIT_URL.'"'))->toBe(1);
});

it('credits the builder on a page inside the panel', function (): void {
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()->getContent();

    expect($html)->toContain(__('trainee.shell.credit', [], 'nl'))
        ->and($html)->toContain('href="'.PANEL_CREDIT_URL.'"')
        ->and(substr_count($html, 'href="'.PANEL_CREDIT_URL.'"'))->toBe(1);
});

it('reads the line in the admin’s own language, not the visitor’s', function (): void {
    $admin = anAdmin();
    $admin->forceFill(['locale' => 'en'])->save();

    $html = (string) $this->actingAs($admin, 'admin')->get('/admin')->assertOk()->getContent();

    expect($html)->toContain(__('trainee.shell.credit', [], 'en'))
        ->and($html)->not->toContain('Gebouwd door');
});

it('paints the line from the surface token, so it follows the panel into dark mode', function (): void {
    // The panel is dark half the time and its dark surface is a token, so the line cannot
    // own a colour: it reads `--vakproef-muted`, whose dark value the token block declares
    // under `:root.dark` - the class Filament adds to `<html>` when the mode is dark. A
    // literal grey here is a line that disappears on the dark panel.
    $html = (string) $this->actingAs(anAdmin(), 'admin')->get('/admin')->assertOk()->getContent();

    expect($html)->toContain('.vakproef-credit')
        ->and($html)->toContain('color: var(--vakproef-muted)')
        // The token block ships the mode-independent selector Filament's toggle matches.
        ->and($html)->toContain(':root.dark');

    expect($html)->not->toMatch('/\.vakproef-credit\s*\{[^}]*color:\s*#/');
});
