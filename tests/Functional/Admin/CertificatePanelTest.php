<?php

declare(strict_types=1);

use App\Filament\Resources\CertificateResource\Pages\ListCertificates;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Vakproef\Certification\Infrastructure\Persistence\CertificateRecord;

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

it('opens the certificate page a trainee can hand to somebody, in its own tab', function (): void {
    $admin = anAdmin();
    $record = CertificateRecord::query()->findOrFail(uuid(500)->toString());

    // The same url the trainee's own card links to, from the list the admin works in, so
    // a screenshot of the page and the list stay two screens.
    Livewire::actingAs($admin, 'admin')
        ->test(ListCertificates::class)
        ->assertActionVisible(TestAction::make('open')->table($record))
        ->assertActionHasUrl(TestAction::make('open')->table($record), route('certificates.show', ['number' => 'CERT-2026-000123']));

    /** @var Testable<ListCertificates> $page */
    $page = Livewire::actingAs($admin, 'admin')->test(ListCertificates::class);

    $action = $page->instance()
        ->getTable()
        ->getFlatActions()['open'];

    expect($action->shouldOpenUrlInNewTab())->toBeTrue();
});

it('has no page to create a certificate by hand', function (): void {
    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/certificates/create')
        ->assertNotFound();
});

it('has no page that shows a single certificate', function (): void {
    // The row used to lead here, from its number and from its eye, to a page that
    // rendered nothing: five columns and an empty body. The page is gone with the
    // links to it, so the address is a 404 like any other that was never a screen.
    $this->actingAs(anAdmin(), 'admin')
        ->get('/admin/certificates/'.uuid(500)->toString())
        ->assertNotFound();
});

it('offers the row exactly two actions, and no link into a record', function (): void {
    $admin = anAdmin();
    $record = CertificateRecord::query()->findOrFail(uuid(500)->toString());
    /** @var Testable<ListCertificates> $page */
    $page = Livewire::actingAs($admin, 'admin')->test(ListCertificates::class);
    $table = $page->instance()->getTable();

    // `open` is the page an employer is handed, in its own tab; `revoke` is the write.
    // An eye that opened an empty screen was the third, and it is the one that went.
    expect(array_keys($table->getFlatActions()))->toBe(['open', 'revoke'])
        ->and($table->getRecordUrl($record))->toBeNull();

    // And the number in the cell is text: a row click is what led to the blank page.
    $this->actingAs($admin, 'admin')
        ->get('/admin/certificates')
        ->assertOk()
        ->assertSee('CERT-2026-000123')
        ->assertDontSee('/admin/certificates/'.uuid(500)->toString(), false);
});
