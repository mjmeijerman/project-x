<?php

declare(strict_types=1);

use Credentia\Shared\Domain\Id;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test suites
|--------------------------------------------------------------------------
|
| Unit        pure PHP, no Laravel bootstrap, no database
| Integration repositories, mappers, outbox, migrations (real MariaDB)
| Functional  HTTP endpoints: status codes, validation, auth
| Arch        layer boundaries, enforced on every run
|
*/

uses(TestCase::class)->in('Functional', 'Integration', 'Arch');
uses(RefreshDatabase::class)->in('Integration');

/**
 * A deterministic version 4 uuid for a test, so a failure names the same id twice.
 */
function uuid(int $number): Id
{
    return Id::fromString(sprintf('00000000-0000-4000-8000-%012d', $number));
}

/**
 * A fixed moment in UTC; the domain never reads the clock itself.
 */
function at(string $moment): DateTimeImmutable
{
    return new DateTimeImmutable($moment, new DateTimeZone('UTC'));
}

/**
 * Empties the enrollment context's own tables.
 *
 * The context writes on its own connection, which is outside the transaction
 * RefreshDatabase wraps around the default connection, so this has to be done by
 * hand in every test that can write there.
 */
function emptyEnrollmentSchema(): void
{
    foreach (['outbox_messages', 'processed_events', 'enrollment_progress', 'enrollments'] as $table) {
        DB::connection('enrollment')->table($table)->delete();
    }
}
