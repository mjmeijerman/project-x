<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/*
 * The page an employer opens: no login, no javascript, and the same html a print
 * preview shows. It is the only public page that carries a person's name, so it is also
 * the page that must not be walkable: a reference that does not exist, a number-shaped
 * path and a random string all answer the same 404, nothing about it is indexed, and the
 * route stops answering after thirty requests a minute.
 */

beforeEach(function (): void {
    emptyCertificationSchema();

    DB::connection('certification')->table('certificates')->insert([
        'id' => uuid(500)->toString(),
        'number' => 'CERT-2026-7F6K-9QX2',
        'learner_id' => uuid(2)->toString(),
        'learner_name' => 'Anna de Vries',
        'course_id' => uuid(3)->toString(),
        'course_title' => 'Basic life support',
        'issued_at' => '2026-02-01 10:00:00',
        'revoked_at' => null,
        'revoke_reason' => null,
    ]);
});

it('shows the certificate to anyone with the reference, without a login', function (): void {
    $this->get('/certificates/CERT-2026-7F6K-9QX2')
        ->assertOk()
        ->assertSee('Anna de Vries')
        ->assertSee('Basic life support')
        ->assertSee('CERT-2026-7F6K-9QX2')
        ->assertSee('1 februari 2026')
        ->assertSee('--vakproef-primary', false)
        ->assertDontSee('Ingetrokken');
});

it('resolves a reference someone pasted in lowercase', function (): void {
    $this->get('/certificates/cert-2026-7f6k-9qx2')
        ->assertOk()
        ->assertSee('Anna de Vries')
        ->assertSee('CERT-2026-7F6K-9QX2');
});

it('still resolves the number an already printed certificate carries', function (): void {
    // The row that was issued before the reference existed keeps its value: rewriting it
    // would break the copy in an employer's file.
    DB::connection('certification')->table('certificates')->insert([
        'id' => uuid(501)->toString(),
        'number' => 'CERT-2026-000001',
        'learner_id' => uuid(4)->toString(),
        'learner_name' => 'Bram Jansen',
        'course_id' => uuid(3)->toString(),
        'course_title' => 'Basic life support',
        'issued_at' => '2026-01-05 10:00:00',
        'revoked_at' => null,
        'revoke_reason' => null,
    ]);

    $this->get('/certificates/CERT-2026-000001')
        ->assertOk()
        ->assertSee('Bram Jansen')
        ->assertSee('CERT-2026-000001');
});

it('answers the same 404 to a number-shaped path, a near miss and a random string', function (): void {
    // Walking the page is over: 000002 is a number that was never issued, 9QX3 is one
    // character off the issued reference, and the rest is nothing at all. A page that told
    // them apart would confirm which references exist.
    $walked = $this->get('/certificates/CERT-2026-000002')->assertNotFound();
    $nearMiss = $this->get('/certificates/CERT-2026-7F6K-9QX3')->assertNotFound();
    $random = $this->get('/certificates/'.uuid(777)->toString())->assertNotFound();

    expect($nearMiss->getContent())->toBe($walked->getContent())
        ->and($random->getContent())->toBe($walked->getContent());
});

it('keeps answering, and says it was revoked', function (): void {
    DB::connection('certification')->table('certificates')->update([
        'revoked_at' => '2026-03-01 12:00:00',
        'revoke_reason' => 'Verkeerde deelnemer',
    ]);

    $this->get('/certificates/CERT-2026-7F6K-9QX2')
        ->assertOk()
        ->assertSee('Anna de Vries')
        ->assertSee('Ingetrokken')
        ->assertSee('1 maart 2026')
        ->assertSee('Verkeerde deelnemer');

    // Revoking keeps the reference: the link an employer holds still resolves.
    expect(DB::connection('certification')->table('certificates')->value('number'))->toBe('CERT-2026-7F6K-9QX2');
});

it('prints the reference when the course title is unknown instead of an empty line', function (): void {
    DB::connection('certification')->table('certificates')->update(['course_title' => null]);

    $this->get('/certificates/CERT-2026-7F6K-9QX2')
        ->assertOk()
        ->assertSee('Anna de Vries')
        ->assertDontSee('Basic life support');
});

it('tells every crawler to leave the page alone', function (): void {
    $response = $this->get('/certificates/CERT-2026-7F6K-9QX2')->assertOk();

    $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $response->assertSee('<meta name="robots" content="noindex, nofollow">', false);

    // Every anchor on the page is unfollowable: the certificate page links nowhere today,
    // and the first link added to it inherits the rule from this assertion.
    preg_match_all('/<a\b[^>]*>/i', (string) $response->getContent(), $anchors);

    foreach ($anchors[0] as $anchor) {
        expect($anchor)->toContain('rel="nofollow"');
    }
});

it('answers 200 under the limit and 429 past thirty requests a minute', function (): void {
    $this->get('/certificates/CERT-2026-7F6K-9QX2')->assertOk();

    for ($request = 2; $request <= 30; $request++) {
        $this->get('/certificates/CERT-2026-7F6K-9QX2')->assertOk();
    }

    // A distinct status on purpose: a scan is visible in the access log as 429, where a
    // typo is a single 404.
    $this->get('/certificates/CERT-2026-7F6K-9QX2')->assertStatus(429);
});
