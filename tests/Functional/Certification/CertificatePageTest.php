<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/*
 * The page an employer opens: no login, no javascript, and the same html a print
 * preview shows. A number that does not exist is a 404; a withdrawn certificate is
 * still a page, and it says so.
 */

beforeEach(function (): void {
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

it('shows the certificate to anyone with the number, without a login', function (): void {
    $this->get('/certificates/CERT-2026-000123')
        ->assertOk()
        ->assertSee('Anna de Vries')
        ->assertSee('Basic life support')
        ->assertSee('CERT-2026-000123')
        ->assertSee('1 februari 2026')
        ->assertSee('--credentia-primary', false)
        ->assertDontSee('Ingetrokken');
});

it('answers 404 for a number that was never issued', function (): void {
    $this->get('/certificates/CERT-2026-999999')->assertNotFound();
});

it('answers 404 for something that is not a certificate number at all', function (): void {
    $this->get('/certificates/'.uuid(500)->toString())->assertNotFound();
});

it('keeps answering, and says it was revoked', function (): void {
    DB::connection('certification')->table('certificates')->update([
        'revoked_at' => '2026-03-01 12:00:00',
        'revoke_reason' => 'Verkeerde deelnemer',
    ]);

    $this->get('/certificates/CERT-2026-000123')
        ->assertOk()
        ->assertSee('Anna de Vries')
        ->assertSee('Ingetrokken')
        ->assertSee('1 maart 2026')
        ->assertSee('Verkeerde deelnemer');
});

it('prints the number when the course title is unknown instead of an empty line', function (): void {
    DB::connection('certification')->table('certificates')->update(['course_title' => null]);

    $this->get('/certificates/CERT-2026-000123')
        ->assertOk()
        ->assertSee('Anna de Vries')
        ->assertDontSee('Basic life support');
});
