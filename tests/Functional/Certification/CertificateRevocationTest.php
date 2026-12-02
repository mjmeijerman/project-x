<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;

/*
 * Revoking over http: the controller dispatches one intent event, the aggregate
 * refuses a second withdrawal, and the row stays where it was.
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

it('refuses an anonymous revocation', function (): void {
    $this->postJson('/certificates/'.uuid(500)->toString().'/revoke', ['reason' => 'Verkeerde deelnemer'])
        ->assertStatus(401);
});

it('refuses a revocation without a reason', function (): void {
    $this->actingAs(User::factory()->create())
        ->postJson('/certificates/'.uuid(500)->toString().'/revoke', [])
        ->assertStatus(422)
        ->assertJsonValidationErrors('reason');

    expect(DB::connection('certification')->table('certificates')->value('revoked_at'))->toBeNull();
});

it('revokes and answers with the end of the chain', function (): void {
    $this->actingAs(User::factory()->create())
        ->postJson('/certificates/'.uuid(500)->toString().'/revoke', ['reason' => 'Verkeerde deelnemer'])
        ->assertOk()
        ->assertJson([
            'number' => 'CERT-2026-000123',
            'learner_name' => 'Anna de Vries',
        ])
        ->assertJsonPath('revoked_at', fn (?string $revokedAt): bool => $revokedAt !== null)
        ->assertJsonPath('revoke_reason', 'Verkeerde deelnemer');

    $row = DB::connection('certification')->table('certificates')->first();

    expect($row)->not->toBeNull()
        ->and($row?->number)->toBe('CERT-2026-000123')
        ->and($row?->revoked_at)->not->toBeNull()
        ->and($row?->revoke_reason)->toBe('Verkeerde deelnemer')
        // The fact the panel and any future consumer react to.
        ->and(DB::connection('certification')->table('certification_outbox_messages')->pluck('event_name')->all())
        ->toBe(['certification.certificate_revoked']);
});

it('answers 409 with a code when the certificate was already revoked', function (): void {
    DB::connection('certification')->table('certificates')->update([
        'revoked_at' => '2026-03-01 12:00:00',
        'revoke_reason' => 'Verkeerde deelnemer',
    ]);

    $this->actingAs(User::factory()->create())
        ->postJson('/certificates/'.uuid(500)->toString().'/revoke', ['reason' => 'Nog een keer'])
        ->assertStatus(409)
        ->assertJson([
            'error' => 'certificate_already_revoked',
            'message' => 'Dit certificaat is al ingetrokken.',
        ]);
});

it('answers 404 with a code for a certificate that does not exist', function (): void {
    $this->actingAs(User::factory()->create())
        ->postJson('/certificates/'.uuid(999)->toString().'/revoke', ['reason' => 'Verkeerde deelnemer'])
        ->assertStatus(404)
        ->assertJson(['error' => 'certificate_not_found']);
});
