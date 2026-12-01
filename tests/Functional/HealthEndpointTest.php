<?php

declare(strict_types=1);

/*
 * Functional: the HTTP surface as a client would see it.
 */

it('answers the health check', function (): void {
    $this->get('/up')
        ->assertOk();
});

it('serves the landing page', function (): void {
    $this->get('/')
        ->assertOk()
        ->assertSee('Credentia');
});

it('answers unknown routes with a 404', function (): void {
    $this->get('/this-route-does-not-exist')
        ->assertNotFound();
});
