<?php

declare(strict_types=1);

use App\Models\AdminUser;
use Illuminate\Support\Facades\DB;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Account\AccountRemoval;
use Vakproef\Shared\Domain\Event\AdminRemovalRequested;
use Vakproef\Shared\Domain\Exception\SelfRemovalRefused;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Domain\Event\TraineeRemovalRequested;
use Vakproef\Trainee\Infrastructure\Persistence\TraineeRecord;

/*
 * The rows the two removals leave, in the outbox and in the account tables.
 *
 * A removal is one command in one transaction: the account row changes and exactly one
 * fact lands in that context's outbox, or neither happens. Deletion records the delete
 * and not a revoke as well, because "the account was revoked and then deleted" is one
 * story with one ending; and the fact that leaves carries an id, never a name, so an
 * outbox table nobody prunes cannot put back what the deletion took away.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptyCatalogSchema();
});

function anAdminRow(string $email): AdminUser
{
    return anAdmin($email);
}

/**
 * The names of the facts a context has recorded, oldest first.
 *
 * @return list<string>
 */
function factsOn(string $connection, string $table): array
{
    $names = DB::connection($connection)
        ->table($table)
        ->orderBy('sequence')
        ->pluck('event_name')
        ->all();

    return array_values(array_map(static fn (mixed $name): string => (string) $name, $names));
}

it('revokes an admin with one fact, and the fact names the person the row still has', function (): void {
    $actor = anAdminRow('beheer@example.test');
    $target = anAdminRow('collega@example.test');

    app(EventDispatcher::class)->dispatch(new AdminRemovalRequested(
        Id::generate(),
        new DateTimeImmutable('2026-01-02 09:00:00'),
        (string) $target->getKey(),
        (string) $actor->getKey(),
        AccountRemoval::Revoke,
        '',
    ));

    expect(factsOn('shared', 'shared_outbox_messages'))->toBe(['admin.access_revoked']);

    $payload = json_decode((string) DB::connection('shared')->table('shared_outbox_messages')->value('payload'), true);

    expect($payload['admin_id'] ?? null)->toBe((string) $target->getKey())
        ->and($payload['email'] ?? null)->toBe('collega@example.test')
        ->and($payload['name'] ?? null)->toBe('Beheer');
});

it('records the deletion and not a second revoke, and keeps the person out of the fact', function (): void {
    $actor = anAdminRow('beheer@example.test');
    $target = anAdminRow('collega@example.test');

    // Something outside the account names it, so the row becomes a tombstone.
    DB::connection('shared')->table('shared_outbox_messages')->insert([
        'event_id' => Id::generate()->toString(),
        'event_name' => 'admin.impersonation_started',
        'payload' => json_encode(['admin_id' => (string) $target->getKey()], JSON_THROW_ON_ERROR),
        'occurred_at' => '2026-01-01 09:00:00',
        'status' => 'dispatched',
        'attempts' => 1,
    ]);

    app(EventDispatcher::class)->dispatch(new AdminRemovalRequested(
        Id::generate(),
        new DateTimeImmutable('2026-01-02 09:00:00'),
        (string) $target->getKey(),
        (string) $actor->getKey(),
        AccountRemoval::Delete,
        'collega@example.test',
    ));

    expect(factsOn('shared', 'shared_outbox_messages'))->toBe(['admin.impersonation_started', 'admin.deleted']);

    $payload = json_decode((string) DB::connection('shared')
        ->table('shared_outbox_messages')
        ->where('event_name', 'admin.deleted')
        ->value('payload'), true);

    expect($payload)->toHaveKey('admin_id')
        ->and($payload)->not->toHaveKey('name')
        ->and($payload)->not->toHaveKey('email');
});

it('refuses the second of two identical revokes, and the outbox keeps one fact', function (): void {
    $actor = anAdminRow('beheer@example.test');
    $target = anAdminRow('collega@example.test');

    foreach ([1, 2] as $ignored) {
        app(EventDispatcher::class)->dispatch(new AdminRemovalRequested(
            Id::generate(),
            new DateTimeImmutable('2026-01-02 09:00:00'),
            (string) $target->getKey(),
            (string) $actor->getKey(),
            AccountRemoval::Revoke,
            '',
        ));
    }

    expect(factsOn('shared', 'shared_outbox_messages'))->toBe(['admin.access_revoked']);
});

it('refuses a removal that names itself, and writes nothing at all', function (): void {
    $actor = anAdminRow('beheer@example.test');

    expect(fn () => app(EventDispatcher::class)->dispatch(new AdminRemovalRequested(
        Id::generate(),
        new DateTimeImmutable('2026-01-02 09:00:00'),
        (string) $actor->getKey(),
        (string) $actor->getKey(),
        AccountRemoval::Revoke,
        '',
    )))->toThrow(SelfRemovalRefused::class);

    expect(factsOn('shared', 'shared_outbox_messages'))->toBe([]);

    $actor->refresh();

    expect($actor->revoked_at)->toBeNull()
        ->and($actor->deleted_at)->toBeNull();
});

it('revokes a trainee with one fact in the trainee outbox', function (): void {
    $learner = aTrainee('anna@example.com');

    app(EventDispatcher::class)->dispatch(new TraineeRemovalRequested(
        Id::generate(),
        new DateTimeImmutable('2026-01-02 09:00:00'),
        Id::fromString((string) $learner->getKey()),
        AccountRemoval::Revoke,
        '',
    ));

    expect(factsOn('trainee', 'trainee_outbox_messages'))->toBe(['trainee.access_revoked']);

    $row = TraineeRecord::query()->findOrFail((string) $learner->getKey());

    expect($row->revoked_at)->not->toBeNull()
        ->and($row->name)->toBe('Anna de Vries');
});

it('keeps a trainee tombstone when an enrollment names them, and the fact carries the id only', function (): void {
    $learner = aTrainee('anna@example.com');
    $learnerId = Id::fromString((string) $learner->getKey());

    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');

    $enrollment = Enrollment::enroll(
        uuid(3),
        $learnerId,
        learnerName('Anna de Vries'),
        uuid(2),
        [uuid(10), uuid(11)],
        [],
        at('2026-01-01 09:00:00'),
    );

    app(EnrollmentRepository::class)->save($enrollment);
    $enrollment->pullEvents();
    $enrollment->withdraw(at('2026-01-02 09:00:00'));
    app(EnrollmentRepository::class)->save($enrollment);

    app(EventDispatcher::class)->dispatch(new TraineeRemovalRequested(
        Id::generate(),
        new DateTimeImmutable('2026-01-02 09:00:00'),
        $learnerId,
        AccountRemoval::Delete,
        'anna@example.com',
    ));

    expect(factsOn('trainee', 'trainee_outbox_messages'))->toBe(['trainee.deleted']);

    $payload = json_decode((string) DB::connection('trainee')
        ->table('trainee_outbox_messages')
        ->where('event_name', 'trainee.deleted')
        ->value('payload'), true);

    expect($payload)->toHaveKey('trainee_id')
        ->and($payload)->not->toHaveKey('name')
        ->and($payload)->not->toHaveKey('email');

    $row = TraineeRecord::query()->findOrFail($learnerId->toString());

    expect($row->deleted_at)->not->toBeNull()
        ->and($row->name)->toBe('Verwijderde deelnemer')
        ->and($row->email)->toBe('verwijderd-'.$learnerId->toString().'@verwijderd.invalid');
});
