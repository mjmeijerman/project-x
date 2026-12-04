<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Vakproef\Certification\Application\Command\IssueCertificate;
use Vakproef\Certification\Domain\Exception\CertificateAlreadyIssued;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Id;

/*
 * The cross-context promise, proven where it can actually break: the enrollment fact
 * arrives through the outbox, exactly one certificate comes out, and a re-delivery
 * changes nothing. No test here may reach into the enrollment schema to build the
 * certificate - if it did, the production path would still be untested.
 */

beforeEach(function (): void {
    emptyCertificationSchema();
    emptyEnrollmentSchema();
    emptyCatalogSchema();
});

it('issues exactly one certificate from a relayed enrollment_completed fact', function (): void {
    seedCourseTitle(uuid(3), 'Basic life support');
    queueEnrollmentCompleted(uuid(910), uuid(2), 'Anna de Vries', uuid(3));

    $exitCode = Artisan::call('outbox:relay');

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('Published 1 outbox message(s), 0 failed this pass.');

    $certificate = DB::connection('certification')->table('certificates')->first();
    $outbox = DB::connection('certification')->table('certification_outbox_messages')->first();

    expect(DB::connection('certification')->table('certificates')->count())->toBe(1)
        ->and($certificate)->not->toBeNull()
        ->and($certificate?->number)->toBe('CERT-'.date('Y').'-000001')
        ->and($certificate?->learner_id)->toBe(uuid(2)->toString())
        ->and($certificate?->learner_name)->toBe('Anna de Vries')
        ->and($certificate?->course_id)->toBe(uuid(3)->toString())
        // The title came from this context's own projection of catalog.course_drafted,
        // never from a call into Catalog.
        ->and($certificate?->course_title)->toBe('Basic life support')
        ->and($certificate?->revoked_at)->toBeNull()
        ->and($outbox?->event_name)->toBe('certification.certificate_issued')
        // The id of the request that finished the enrollment survives both hops.
        ->and($outbox?->correlation_id)->toBe(uuid(950)->toString())
        ->and(json_decode((string) $outbox?->payload, true)['number'])->toBe($certificate?->number);
});

it('issues no second certificate when the same fact is delivered again', function (): void {
    queueEnrollmentCompleted(uuid(910), uuid(2), 'Anna de Vries', uuid(3));
    Artisan::call('outbox:relay');

    // The outbox is at-least-once: the same event id comes back, as pending again.
    DB::connection('enrollment')->table('outbox_messages')->update(['status' => 'pending']);
    Artisan::call('outbox:relay');

    expect(DB::connection('certification')->table('certificates')->count())->toBe(1)
        ->and(DB::connection('certification')->table('certification_processed_events')->count())->toBe(1)
        ->and(DB::connection('certification')->table('certification_outbox_messages')->count())->toBe(1);
});

it('numbers certificates per year, one after the other', function (): void {
    queueEnrollmentCompleted(uuid(910), uuid(2), 'Anna de Vries', uuid(3));
    queueEnrollmentCompleted(uuid(911), uuid(4), 'Bram Jansen', uuid(3));

    Artisan::call('outbox:relay');

    $numbers = DB::connection('certification')->table('certificates')->orderBy('learner_name')->pluck('number')->all();

    expect($numbers)->toBe([
        'CERT-'.date('Y').'-000001',
        'CERT-'.date('Y').'-000002',
    ]);
});

it('refuses a second certificate for the same learner and course', function (): void {
    queueEnrollmentCompleted(uuid(910), uuid(2), 'Anna de Vries', uuid(3));
    Artisan::call('outbox:relay');

    // A different fact id about the same pair: not a re-delivery, so the rule applies.
    app(CommandBus::class)->dispatch(new IssueCertificate(
        Id::fromString(uuid(912)->toString()),
        uuid(2),
        'Anna de Vries',
        uuid(3),
        at('2020-02-01 09:00:00'),
    ));
})->throws(CertificateAlreadyIssued::class);

it('reads nothing from the enrollment or catalog schema while it issues', function (): void {
    seedCourseTitle(uuid(3), 'Basic life support');

    // Every connection in this deployment points somewhere; the rule is about the
    // tables a query names, so the listener records the sql of all of them.
    $touched = [];

    DB::listen(function ($query) use (&$touched): void {
        $touched[] = $query->sql;
    });

    app(CommandBus::class)->dispatch(new IssueCertificate(
        uuid(910),
        uuid(2),
        'Anna de Vries',
        uuid(3),
        at('2020-02-01 09:00:00'),
    ));

    $foreign = array_values(array_filter(
        $touched,
        fn (string $sql): bool => preg_match('/`(enrollments|enrollment_progress|course_curriculum|outbox_messages|processed_events|courses|course_lessons|course_prerequisites|catalog_outbox_messages)`/', $sql) === 1,
    ));

    expect(DB::connection('certification')->table('certificates')->count())->toBe(1)
        ->and($touched)->not->toBe([])
        ->and($foreign)->toBe([]);
});
