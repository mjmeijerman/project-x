<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Vakproef\Certification\Application\Command\IssueCertificate;
use Vakproef\Certification\Domain\CertificateReferenceBytes;
use Vakproef\Certification\Domain\Exception\CertificateAlreadyIssued;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Id;

/*
 * The cross-context promise, proven where it can actually break: the enrollment fact
 * arrives through the outbox, exactly one certificate comes out, and a re-delivery
 * changes nothing. No test here may reach into the enrollment schema to build the
 * certificate - if it did, the production path would still be untested.
 */

/**
 * Hands the drawing rule the bytes a test chose, so "this reference is already taken"
 * can be produced on purpose instead of waited for: ~39 bits never collide on their own.
 */
final class ChosenReferenceBytes implements CertificateReferenceBytes
{
    /** @var list<int> */
    private array $bytes;

    private int $drawn = 0;

    /**
     * One draw per reference, eight usable bytes each: the order is the order they are
     * handed out in.
     */
    public function __construct(int ...$draws)
    {
        $this->bytes = array_values($draws);
    }

    public function byte(): int
    {
        return $this->bytes[$this->drawn++ % count($this->bytes)];
    }
}

/**
 * The eight drawn characters of a reference, without the prefix and the grouping dashes.
 */
function referenceDraw(string $reference): string
{
    return str_replace('-', '', substr($reference, strlen('CERT-2026-')));
}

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
        ->and($certificate?->number)->toMatch('/^CERT-'.date('Y').'-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}$/')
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

it('draws two references: different, well formed, and neither of them an ordinal', function (): void {
    queueEnrollmentCompleted(uuid(910), uuid(2), 'Anna de Vries', uuid(3));
    queueEnrollmentCompleted(uuid(911), uuid(4), 'Bram Jansen', uuid(3));

    Artisan::call('outbox:relay');

    $numbers = DB::connection('certification')->table('certificates')->pluck('number')->all();

    expect($numbers)->toHaveCount(2)
        ->and(array_unique($numbers))->toHaveCount(2)
        ->and($numbers[0])->toMatch('/^CERT-'.date('Y').'-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}$/')
        ->and($numbers[1])->toMatch('/^CERT-'.date('Y').'-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}$/')
        // Neither carries a sequence, so nothing about the first says anything about the
        // second: walking the public page from one to the next is over.
        ->and(preg_grep('/^CERT-'.date('Y').'-\d{6}$/', $numbers))->toBe([]);
});

it('draws a hundred references that are all unique, all well formed and free of A E I O U and L', function (): void {
    frozenClock('2026-02-01 10:00:00');

    for ($issue = 0; $issue < 100; $issue++) {
        app(CommandBus::class)->dispatch(new IssueCertificate(
            Id::fromString(uuid(2000 + $issue)->toString()),
            uuid(3000 + $issue),
            'Learner '.$issue,
            uuid(3),
            at('2020-02-01 09:00:00'),
        ));
    }

    $numbers = DB::connection('certification')->table('certificates')->pluck('number')->all();

    expect($numbers)->toHaveCount(100)
        ->and(array_unique($numbers))->toHaveCount(100)
        // The eight drawn characters only: the fixed prefix carries an E of its own.
        ->and(preg_match('/[AEIOUL]/', implode('', array_map(referenceDraw(...), $numbers))))->toBe(0)
        ->and(preg_grep('/^CERT-2026-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}-[0-9BCDFGHJKMNPQRSTVWXYZ]{4}$/', $numbers))->toHaveCount(100)
        // The year is the only part they share with each other; nothing later in the
        // reference moves with the order they were issued in.
        ->and(preg_grep('/^CERT-2026-\d{6}$/', $numbers))->toBe([]);
});

it('retries a drawn reference the store already carries', function (): void {
    frozenClock('2026-02-01 10:00:00');

    DB::connection('certification')->table('certificates')->insert([
        'id' => uuid(520)->toString(),
        'number' => 'CERT-2026-7H0Z-33CP',
        'learner_id' => uuid(4)->toString(),
        'learner_name' => 'Bram Jansen',
        'course_id' => uuid(9)->toString(),
        'course_title' => null,
        'issued_at' => '2026-01-20 10:00:00',
        'revoked_at' => null,
        'revoke_reason' => null,
    ]);

    // The first draw is the reference the row above already has; the second is not.
    $this->app->instance(CertificateReferenceBytes::class, new ChosenReferenceBytes(
        7, 15, 0, 29, 3, 3, 11, 20,
        7, 15, 0, 29, 3, 3, 11, 21,
    ));

    app(CommandBus::class)->dispatch(new IssueCertificate(
        Id::fromString(uuid(913)->toString()),
        uuid(2),
        'Anna de Vries',
        uuid(3),
        at('2020-02-01 09:00:00'),
    ));

    expect(DB::connection('certification')->table('certificates')->where('learner_id', uuid(2)->toString())->value('number'))
        ->toBe('CERT-2026-7H0Z-33CQ');
});

it('gives up after a bounded number of attempts instead of looping', function (): void {
    frozenClock('2026-02-01 10:00:00');

    DB::connection('certification')->table('certificates')->insert([
        'id' => uuid(520)->toString(),
        'number' => 'CERT-2026-7H0Z-33CP',
        'learner_id' => uuid(4)->toString(),
        'learner_name' => 'Bram Jansen',
        'course_id' => uuid(9)->toString(),
        'course_title' => null,
        'issued_at' => '2026-01-20 10:00:00',
        'revoked_at' => null,
        'revoke_reason' => null,
    ]);

    // A source that only ever draws the taken reference: five attempts, then a refusal.
    $this->app->instance(CertificateReferenceBytes::class, new ChosenReferenceBytes(7, 15, 0, 29, 3, 3, 11, 20));

    expect(function (): void {
        app(CommandBus::class)->dispatch(new IssueCertificate(
            Id::fromString(uuid(913)->toString()),
            uuid(2),
            'Anna de Vries',
            uuid(3),
            at('2020-02-01 09:00:00'),
        ));
    })->toThrow(RuntimeException::class);

    expect(DB::connection('certification')->table('certificates')->count())->toBe(1);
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
