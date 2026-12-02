<?php

declare(strict_types=1);

use App\Models\AdminUser;
use Credentia\Shared\Domain\Id;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
    foreach (['course_curriculum', 'outbox_messages', 'processed_events', 'enrollment_progress', 'enrollments'] as $table) {
        DB::connection('enrollment')->table($table)->delete();
    }
}

/**
 * Empties the catalog context's own tables, outbox included.
 */
function emptyCatalogSchema(): void
{
    foreach (['catalog_outbox_messages', 'course_prerequisites', 'course_lessons', 'courses'] as $table) {
        DB::connection('catalog')->table($table)->delete();
    }
}

/**
 * An admin for the panel: the account the console command creates in production.
 */
function anAdmin(string $email = 'beheer@example.com'): AdminUser
{
    return AdminUser::query()->create([
        'name' => 'Beheer',
        'email' => $email,
        'password' => Hash::make('geheim'),
    ]);
}

/**
 * Empties the shared schema: the admin users and the translation overrides.
 *
 * Like the context schemas it lives on its own connection, so RefreshDatabase's
 * transaction around the default connection does not reach it.
 */
function emptySharedSchema(): void
{
    foreach (['translations', 'admin_users'] as $table) {
        DB::connection('shared')->table($table)->delete();
    }
}

/**
 * Puts a course in Enrollment's curriculum projection the way a relayed Catalog fact
 * would, for the tests that are about Enrollment and not about the relay.
 *
 * @param  list<Id>  $lessons
 * @param  list<array{lesson_id: string, required_lesson_ids: list<string>}>  $prerequisites
 */
function seedCourseCurriculum(
    Id $courseId,
    array $lessons,
    array $prerequisites = [],
    string $status = 'published',
    int $version = 1,
): void {
    $rows = [];

    foreach (array_values($lessons) as $index => $lessonId) {
        $rows[] = [
            'lesson_id' => $lessonId->toString(),
            'title' => sprintf('Lesson %d', $index + 1),
            'position' => $index + 1,
        ];
    }

    DB::connection('enrollment')->table('course_curriculum')->updateOrInsert(
        ['course_id' => $courseId->toString()],
        [
            'version' => $version,
            'status' => $status,
            'lessons' => json_encode($rows, JSON_THROW_ON_ERROR),
            'prerequisites' => json_encode($prerequisites, JSON_THROW_ON_ERROR),
            'source_event_id' => uuid(900)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}
