<?php

declare(strict_types=1);

/*
 * The page the front door's one action opens.
 *
 * It is public, and it has to stay usable: a visitor whose invitation expired has no
 * other door, and the form on it is the same request the expired page makes. One heading,
 * one field, one button.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
});

it('explains how an invitation arrives and offers to send a new one', function (): void {
    $response = $this->get(route('trainee.invitation.request'));

    $response->assertOk()
        ->assertSee(__('trainee.invitation.request.title'))
        ->assertSee(__('trainee.invitation.request.explain'))
        ->assertSee(__('trainee.invitation.request.lost'))
        ->assertSee('action="'.route('trainee.invitation.resend').'"', false);

    expect(substr_count((string) $response->getContent(), '<h1'))->toBe(1);
});

it('prints every word it shows, and never a translation key', function (): void {
    expect((string) $this->get(route('trainee.invitation.request'))->getContent())
        ->not->toContain('trainee.invitation.request.')
        ->not->toContain('trainee.invitation.resend.');
});

it('is reachable without a session, and leads back to the front door', function (): void {
    $this->get(route('trainee.invitation.request'))
        ->assertOk()
        ->assertSee('href="'.route('home').'"', false)
        ->assertDontSee('href="'.route('login').'"', false);
});
