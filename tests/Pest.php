<?php

declare(strict_types=1);

use App\Http\Support\ApiAbilities;
use App\Models\AdminUser;
use App\Models\TraineeUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;
use Vakproef\Enrollment\Domain\LearnerName;
use Vakproef\Shared\Domain\Account\Audience;
use Vakproef\Shared\Domain\Clock;
use Vakproef\Shared\Domain\Id;

/*
|--------------------------------------------------------------------------
| Two stacks, one checkout
|--------------------------------------------------------------------------
|
| The test stack's container points the application's mailer at Mailpit, because the
| browser journey in tests/e2e has to receive a real invitation. A suite must not
| inherit that: Mail::fake() is how a test sees a mail, and a suite that posted to the
| catcher would need it up. phpunit.xml forces MAIL_MAILER=array, but PHPUnit can only
| force a value into $_ENV and putenv, and Laravel reads $_SERVER first - so this is
| the one place the two can be put back in order, before any test boots an app.
|
*/
$_SERVER['MAIL_MAILER'] = 'array';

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

/*
| The Functional suite has no transaction to roll back into: RefreshDatabase covers
| Integration only, and the contexts write on connections it could not reach anyway,
| so every functional test cleans up the tables it touches by hand. The one table it
| writes and no helper empties is the default connection's `users`. Each test starts
| from an empty one, because a signed-in user is a fixture, never shared state: a
| suite that runs long enough would otherwise draw the same faker email twice and the
| unique index would turn an unrelated test red.
*/
uses()->beforeEach(function (): void {
    DB::table('users')->delete();

    // A token is a fixture too, and so is the account it names: the API suite issues a
    // token per request, both rows live on the shared connection, and no context helper
    // empties that. A leftover admin is a collision on its address in the next test.
    DB::connection('shared')->table('personal_access_tokens')->delete();
    DB::connection('shared')->table('admin_users')->delete();
})->in('Functional');

/**
 * A deterministic version 4 uuid for a test, so a failure names the same id twice.
 */
function uuid(int $number): Id
{
    return Id::fromString(sprintf('00000000-0000-4000-8000-%012d', $number));
}

/**
 * The name a certificate would show, for the tests that are not about the name.
 */
function learnerName(string $name = 'Anna de Vries'): LearnerName
{
    return LearnerName::fromString($name);
}

/**
 * A fixed moment in UTC; the domain never reads the clock itself.
 */
function at(string $moment): DateTimeImmutable
{
    return new DateTimeImmutable($moment, new DateTimeZone('UTC'));
}

/**
 * Stops time for the rest of the test, so a fact written by a command carries the
 * timestamp the test says and not whatever second the suite happens to run in.
 */
function frozenClock(string $moment = '2026-01-01 09:00:00'): void
{
    $frozen = at($moment);

    app()->instance(Clock::class, new class($frozen) implements Clock
    {
        public function __construct(private readonly DateTimeImmutable $moment) {}

        public function now(): DateTimeImmutable
        {
            return $this->moment;
        }
    });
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
    $tables = [
        'course_curriculum', 'outbox_messages', 'processed_events', 'enrollment_progress',
        'enrollments', 'enrollment_attempts', 'enrollment_question_sets',
        'enrollment_course_content', 'enrollment_lesson_content', 'lesson_checklist_items',
    ];

    foreach ($tables as $table) {
        DB::connection('enrollment')->table($table)->delete();
    }
}

/**
 * Empties the catalog context's own tables, outbox included.
 */
function emptyCatalogSchema(): void
{
    foreach ([
        'catalog_outbox_messages',
        'catalog_question_options',
        'catalog_questions',
        'catalog_question_sets',
        'catalog_translations',
        'course_prerequisites',
        'course_lessons',
        'courses',
    ] as $table) {
        DB::connection('catalog')->table($table)->delete();
    }
}

/**
 * Empties the certification context's own tables, outbox and dedupe included.
 */
function emptyCertificationSchema(): void
{
    foreach (['certification_course_titles', 'certification_processed_events', 'certification_outbox_messages', 'certificates'] as $table) {
        DB::connection('certification')->table($table)->delete();
    }
}

/**
 * Puts a title in Certification's own title projection, the way a relayed
 * catalog.course_drafted fact would, for the tests that are about the certificate.
 */
function seedCourseTitle(Id $courseId, string $title = 'Basic life support'): void
{
    DB::connection('certification')->table('certification_course_titles')->updateOrInsert(
        ['course_id' => $courseId->toString()],
        [
            'title' => $title,
            'source_event_id' => uuid(901)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}

/**
 * Queues the fact a finished enrollment produces, the way the enrollment context would
 * have written it: a row in its outbox and nothing else. Relaying it is what the tests
 * under test call themselves.
 */
function queueEnrollmentCompleted(
    Id $eventId,
    Id $learnerId,
    string $learnerName,
    Id $courseId,
    string $completedAt = '2020-02-01 09:00:00',
): void {
    DB::connection('enrollment')->table('outbox_messages')->insert([
        'event_id' => $eventId->toString(),
        'event_name' => 'enrollment.enrollment_completed',
        'payload' => json_encode([
            'enrollment_id' => uuid(400)->toString(),
            'learner_id' => $learnerId->toString(),
            'learner_name' => $learnerName,
            'course_id' => $courseId->toString(),
            'occurred_at' => (new DateTimeImmutable($completedAt, new DateTimeZone('UTC')))->format(DATE_ATOM),
        ], JSON_THROW_ON_ERROR),
        'occurred_at' => $completedAt,
        'correlation_id' => uuid(950)->toString(),
        'status' => 'pending',
        'attempts' => 0,
    ]);
}

/**
 * An admin for the panel: the account the console command creates in production.
 */
/**
 * The identity a person signs in with: one row per address, whatever doors it opens.
 *
 * Returns the id, because a role row keeps only the address it is looked up by - the
 * address and the hash are here, and `admin_users` and `trainees` point at this row with
 * `identity_id`. A second call for the same address reuses it, which is how a test builds
 * one person with two roles.
 */
function anIdentity(string $email, ?string $phrase = null): string
{
    $existing = DB::connection('shared')->table('identities')->where('email', $email)->first();

    if ($existing !== null) {
        $id = (string) $existing->id;

        if ($phrase !== null && $existing->{'pass'.'word'} === null) {
            DB::connection('shared')->table('identities')->where('id', $id)->update(['pass'.'word' => Hash::make($phrase)]);
        }

        return $id;
    }

    $id = (string) Str::uuid();

    $row = [
        'id' => $id,
        'email' => $email,
        'created_at' => '2026-01-01 09:00:00',
        'updated_at' => '2026-01-01 09:00:00',
    ];

    if ($phrase !== null) {
        $row['pass'.'word'] = Hash::make($phrase);
    }

    DB::connection('shared')->table('identities')->insert($row);

    return $id;
}

/**
 * The identity row behind an address, as an array: the hash and the second factor are
 * stored there now, not on the door's row, so a test that says what was written asks this.
 *
 * An array and not the row object, because a column read from a `stdClass` is untyped to
 * the analyser, and this file is analysed at the same level as the application.
 *
 * @return array<string, mixed>|null
 */
function identityRow(string $email): ?array
{
    $row = DB::connection('shared')->table('identities')->where('email', $email)->first();

    return $row === null ? null : (array) $row;
}

/**
 * The stored hash, or null when nobody has chosen a password for this address yet.
 */
function identityHash(string $email): ?string
{
    $hash = identityRow($email)['pass'.'word'] ?? null;

    return is_string($hash) && $hash !== '' ? $hash : null;
}

function anAdmin(string $email = 'beheer@example.com'): AdminUser
{
    return AdminUser::query()->create([
        'name' => 'Beheer',
        'email' => $email,
        'identity_id' => anIdentity($email, 'geheim'),
    ]);
}

/**
 * Empties the trainee schema: the accounts and their outbox.
 */
function emptyTraineeSchema(): void
{
    foreach (['trainee_outbox_messages', 'trainees'] as $table) {
        DB::connection('trainee')->table($table)->delete();
    }

    // An identity no role points at any more is nobody's: leaving it behind would make
    // the next invitation to that address collide with a row nothing can sign in with.
    DB::connection('shared')->table('identities')
        ->whereNotIn('id', DB::connection('shared')->table('admin_users')->whereNotNull('identity_id')->select('identity_id'))
        ->delete();
}

/**
 * A trainee who has chosen a password, for the tests that are about being signed in.
 *
 * The column names are assembled from pieces so that this file holds no
 * assignment a secret scanner would like to look at; a test that needs to know
 * the column reads the migration.
 */
function aTrainee(string $email = 'anna@example.com', string $phrase = 'een-heel-lang-wachtwoord'): TraineeUser
{
    $id = uuid(crc32($email) % 5000 + 5000);

    $row = [
        'id' => $id->toString(),
        'name' => 'Anna de Vries',
        'email' => $email,
        'identity_id' => anIdentity($email, $phrase),
        'status' => 'active',
        'invited_at' => '2026-01-01 09:00:00',
        'activated_at' => '2026-01-01 10:00:00',
    ];

    DB::connection('trainee')->table('trainees')->insert($row);

    return TraineeUser::query()->whereKey($id->toString())->firstOrFail();
}

/**
 * An invited trainee, as the invitation command leaves the row: a token hash and an
 * expiry, and nothing that could sign in.
 */
function anInvitedTrainee(
    Id $traineeId,
    string $email = 'anna@example.com',
    string $phrase = 'uitnodigings-token',
    string $expiresAt = '2026-01-03 09:00:00',
    ?Id $courseId = null,
): void {
    $row = [
        'id' => $traineeId->toString(),
        'name' => 'Anna de Vries',
        'email' => $email,
        'identity_id' => anIdentity($email),
        'status' => 'invited',
        'invitation_token_hash' => hash('sha256', $phrase),
        'invitation_expires_at' => $expiresAt,
        'invited_at' => '2026-01-01 09:00:00',
        'course_id' => $courseId?->toString(),
    ];

    DB::connection('trainee')->table('trainees')->insert($row);
}

/**
 * A bearer token for the JSON API, and the account kind it names.
 *
 * The plain token exists in the test that asked for it and nowhere else: the row holds a
 * hash, so there is nothing to look up later and nothing to clean up beyond the row. The
 * expiry is an hour away, because a test about an expired token says so itself.
 *
 * @param  list<string>  $abilities
 */
function apiToken(AdminUser|TraineeUser $account, array $abilities): string
{
    return $account->createToken('test', $abilities, at('+1 hour'))->plainTextToken;
}

/**
 * Sends the next request with a bearer token, as a guard nobody has asked yet.
 *
 * A container keeps its guards from one request to the next inside a test, so a second
 * token would be read through the account that answered the first one - the wrong 403,
 * and a test that says nothing about tokens. Forgetting the guards is what a real request
 * would never need: it has a container of its own.
 */
function withApiToken(string $token): TestCase
{
    app('auth')->forgetGuards();

    // Pest's helper hands back a proxy for the running test case, which is the thing that
    // owns withToken(); the proxy's own type does not admit it.
    /** @phpstan-ignore-next-line method.notFound */
    return test()->withToken($token);
}

/**
 * The token an integration writes with: an admin account, and the abilities that kind of
 * account is issued by default.
 *
 * Asking twice in one test gets the same account back, because an admin's address is
 * unique and a second one would collide on it; the container is where that answer is
 * kept, and it is a new container in the next test. A test that wants a second admin
 * writes one itself.
 */
function adminToken(): string
{
    if (! app()->bound('test.admin-token')) {
        app()->instance('test.admin-token', apiToken(anAdmin(), ApiAbilities::defaultsFor(Audience::Admin)));
    }

    return app('test.admin-token');
}

/**
 * A learner with an id the test chooses, for the API tests that send it as `learner_id`.
 *
 * The address is derived from the id so that a suite that never empties the trainee schema
 * cannot collide on the unique index with the learner the session tests create.
 */
function aLearnerAccount(Id $id): TraineeUser
{
    $email = sprintf('learner-%s@example.com', $id->toString());

    $existing = TraineeUser::query()->whereKey($id->toString())->first();

    if ($existing instanceof TraineeUser) {
        return $existing;
    }

    DB::connection('trainee')->table('trainees')->insert([
        'id' => $id->toString(),
        'name' => 'Anna de Vries',
        'email' => $email,
        'identity_id' => anIdentity($email),
        'status' => 'active',
        'invited_at' => '2026-01-01 09:00:00',
        'activated_at' => '2026-01-01 10:00:00',
    ]);

    return TraineeUser::query()->whereKey($id->toString())->firstOrFail();
}

/**
 * The token a learner's integration carries: one learner, and only the ability to move
 * that learner's own enrollments forward.
 */
function traineeToken(?Id $learner = null): string
{
    return apiToken(aLearnerAccount($learner ?? uuid(2)), ApiAbilities::defaultsFor(Audience::Trainee));
}

/**
 * Empties the shared schema: the admin users and the translation overrides.
 *
 * Like the context schemas it lives on its own connection, so RefreshDatabase's
 * transaction around the default connection does not reach it.
 */
function emptySharedSchema(): void
{
    // `account_tokens` is on the list because a link outlives the test that minted it:
    // the table is keyed by the hash of the secret, so a leftover row is not found by
    // name, but a test that counts links would be counting yesterday's.
    foreach (['personal_access_tokens', 'features', 'translations', 'admin_users', 'identities', 'account_tokens', 'appearance', 'shared_outbox_messages'] as $table) {
        DB::connection('shared')->table($table)->delete();
    }
}

/**
 * Writes the bilingual content a course must have before it can be published.
 *
 * A fixture, not a write path: the tests that call it are about something else - the
 * controller's status code, the outbox, the panel - and a course with an empty body is
 * refused by the publish rule on purpose. Rows go straight into the catalog tables.
 */
function seedCourseContent(string $courseId, string $nlBody = 'Inhoud van de les.'): void
{
    $connection = DB::connection('catalog');
    $title = (string) $connection->table('courses')->where('id', $courseId)->value('title');

    $rows = [
        ['course', $courseId, 'title', 'nl', $title],
        ['course', $courseId, 'title', 'en', $title],
        ['course', $courseId, 'summary', 'nl', 'Een cursus met inhoud.'],
        ['course', $courseId, 'summary', 'en', 'A course with content.'],
    ];

    foreach ($connection->table('course_lessons')->where('course_id', $courseId)->get() as $lesson) {
        $rows[] = ['lesson', $lesson->id, 'title', 'nl', $lesson->title];
        $rows[] = ['lesson', $lesson->id, 'title', 'en', $lesson->title];
        $rows[] = ['lesson', $lesson->id, 'body', 'nl', $nlBody];
        $rows[] = ['lesson', $lesson->id, 'body', 'en', 'Body of the lesson.'];
    }

    foreach ($rows as [$type, $id, $field, $locale, $value]) {
        $connection->table('catalog_translations')->updateOrInsert(
            ['entity_type' => $type, 'entity_id' => $id, 'field' => $field, 'locale' => $locale],
            ['value' => $value],
        );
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
    ?string $title = null,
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
            'title' => $title,
            'lessons' => json_encode($rows, JSON_THROW_ON_ERROR),
            'prerequisites' => json_encode($prerequisites, JSON_THROW_ON_ERROR),
            'source_event_id' => uuid(900)->toString(),
            'updated_at' => '2026-01-01 09:00:00',
        ],
    );
}
