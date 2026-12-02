<?php

declare(strict_types=1);

use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use Credentia\Certification\Infrastructure\Persistence\CertificateRecord;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * The panel offers one write on a certificate, and it is the same write the api offers:
 * an intent event, guarded by the aggregate's own answer about whether it is allowed.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyCertificationSchema();

    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');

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

it('lists the certificates in the navigation', function (): void {
    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/certificates')
        ->assertOk()
        ->assertSee('CERT-2026-000123')
        ->assertSee('Anna de Vries');
});

it('revokes through the panel and hides the action afterwards', function (): void {
    $admin = anAdmin();
    $record = CertificateRecord::query()->findOrFail(uuid(500)->toString());

    Livewire::actingAs($admin, 'admin')
        ->test(ListCertificates::class)
        ->assertActionVisible(TestAction::make('revoke')->table($record))
        ->callAction(TestAction::make('revoke')->table($record), data: ['reason' => 'Verkeerde deelnemer'])
        ->assertHasNoActionErrors()
        ->assertActionHidden(TestAction::make('revoke')->table(CertificateRecord::query()->findOrFail(uuid(500)->toString())));

    $row = DB::connection('certification')->table('certificates')->first();

    expect($row)->not->toBeNull()
        ->and($row?->revoke_reason)->toBe('Verkeerde deelnemer')
        ->and($row?->revoked_at)->not->toBeNull();
});

it('has no page to create a certificate by hand', function (): void {
    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/certificates/create')
        ->assertNotFound();
});
