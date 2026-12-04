<?php

declare(strict_types=1);

use App\Filament\Resources\TraineeResource\Pages\ListTrainees;
use App\Models\TraineeUser;
use App\Support\Accounts;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Infrastructure\Persistence\TraineeRecord;

/*
 * Removing a trainee, from the panel to the row.
 *
 * Same two verbs as an admin, with one rule that only a learner has: a seat is access,
 * so an active enrollment is refused by name - "cancel that enrollment first" - rather
 * than quietly cancelled along with the account. Revoking keeps the row and the records
 * that name it; deleting removes the person, and keeps a tombstone when an enrollment or
 * a certificate still points at them.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');

    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
    Mail::fake();

    // One admin per test: the panel queries the shared schema, and `anAdmin()` inserts.
    $this->admin = anAdmin();
});

/**
 * A learner with the seat the panel shows: the trainee row the guard signs in, and the
 * enrollment that is that learner's access to the course.
 *
 * @return array{record: TraineeRecord, learner: TraineeUser, enrollment: Enrollment}
 */
function traineeWithASeat(): array
{
    $learner = aTrainee('anna@example.com');
    $learnerId = Id::fromString((string) $learner->getKey());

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

    DB::connection('trainee')->table('trainees')->where('id', $learnerId->toString())->update([
        'course_id' => uuid(2)->toString(),
        'enrollment_id' => $enrollment->id()->toString(),
    ]);

    return [
        'record' => TraineeRecord::query()->findOrFail($learnerId->toString()),
        'learner' => $learner,
        'enrollment' => $enrollment,
    ];
}

/**
 * Presses an action on the panel's trainee list, as the instance's admin.
 */
function removeTraineeThroughThePanel(TraineeRecord $record, string $action, ?string $confirmation = null): mixed
{
    return Livewire::actingAs(test()->admin, 'admin')
        ->test(ListTrainees::class)
        ->callAction(
            TestAction::make($action)->table($record),
            data: $confirmation === null ? [] : ['confirmation' => $confirmation],
        );
}

it('refuses a trainee who still holds a seat, and names the course in the sentence', function (): void {
    ['record' => $record] = traineeWithASeat();

    removeTraineeThroughThePanel($record, 'revokeAccess')
        ->assertNotified(Notification::make()
            ->title(__('errors.trainee_has_active_enrolment', ['course' => 'EHBO voor de praktijk']))
            ->body('trainee_has_active_enrolment')
            ->danger());

    // Nothing happened to either row: the seat is still there and the account still
    // works, because the admin has one thing to do first and the panel said which.
    expect($record->refresh()->revoked_at)->toBeNull();
    expect(DB::connection('enrollment')->table('enrollments')->value('status'))->toBe('active');
});

it('revokes a trainee once the seat is withdrawn, and refuses the sign-in', function (): void {
    ['record' => $record, 'learner' => $learner, 'enrollment' => $enrollment] = traineeWithASeat();

    $enrollment->withdraw(at('2026-01-02 09:00:00'));
    app(EnrollmentRepository::class)->save($enrollment);

    removeTraineeThroughThePanel($record, 'revokeAccess')->assertHasNoActionErrors();

    $record->refresh();

    expect($record->revoked_at)->not->toBeNull()
        ->and($record->name)->toBe('Anna de Vries')
        ->and($record->email)->toBe('anna@example.com');

    expect(Auth::guard('trainee')->attempt(['email' => 'anna@example.com', 'password' => 'een-heel-lang-wachtwoord']))
        ->toBeFalse();

    // The reset page answers an unknown address the same way, and mails nothing.
    $this->post(route('password.request.send'), ['email' => 'anna@example.com'])
        ->assertRedirect(route('password.request.show'));

    Mail::assertNothingSent();
});

it('signs a revoked trainee out of the page that was open', function (): void {
    ['record' => $record, 'learner' => $learner, 'enrollment' => $enrollment] = traineeWithASeat();

    expect(Auth::guard('trainee')->attempt(['email' => 'anna@example.com', 'password' => 'een-heel-lang-wachtwoord']))
        ->toBeTrue();
    Auth::forgetGuards();

    $enrollment->withdraw(at('2026-01-02 09:00:00'));
    app(EnrollmentRepository::class)->save($enrollment);

    removeTraineeThroughThePanel($record, 'revokeAccess');

    $this->get('/mijn-cursussen')->assertRedirect('/login');
});

it('takes a revoked trainee out of the list, so no impersonation can start from it', function (): void {
    ['record' => $record, 'enrollment' => $enrollment] = traineeWithASeat();

    $enrollment->withdraw(at('2026-01-02 09:00:00'));
    app(EnrollmentRepository::class)->save($enrollment);

    removeTraineeThroughThePanel($record, 'revokeAccess');

    Livewire::actingAs($this->admin, 'admin')
        ->test(ListTrainees::class)
        ->assertCanNotSeeTableRecords([$record->refresh()]);
});

it('deletes a trainee nothing points at, and frees the address', function (): void {
    $learner = aTrainee('anna@example.com');
    $record = TraineeRecord::query()->findOrFail((string) $learner->getKey());

    removeTraineeThroughThePanel($record, 'deleteAccount', 'anna@example.com')->assertHasNoActionErrors();

    expect(TraineeRecord::query()->whereKey($record->getKey())->exists())->toBeFalse();

    // Free means free: the same address can be invited again without a unique-index
    // collision, which is the point of deleting rather than revoking.
    DB::connection('trainee')->table('trainees')->insert([
        'id' => uuid(88)->toString(),
        'name' => 'Anna de Vries',
        'email' => 'anna@example.com',
        'status' => 'invited',
        'invited_at' => '2026-01-02 09:00:00',
    ]);

    expect(TraineeRecord::query()->where('email', 'anna@example.com')->value('id'))->toBe(uuid(88)->toString());
});

it('keeps a tombstone when an enrollment points at the trainee', function (): void {
    ['record' => $record, 'enrollment' => $enrollment] = traineeWithASeat();

    $enrollment->withdraw(at('2026-01-02 09:00:00'));
    app(EnrollmentRepository::class)->save($enrollment);

    removeTraineeThroughThePanel($record, 'deleteAccount', 'anna@example.com')->assertHasNoActionErrors();

    $tombstone = TraineeRecord::query()->whereKey($record->getKey())->first();

    expect($tombstone)->not->toBeNull()
        ->and($tombstone?->deleted_at)->not->toBeNull()
        ->and($tombstone?->revoked_at)->not->toBeNull()
        ->and($tombstone?->name)->toBe('Verwijderde deelnemer')
        ->and($tombstone?->email)->toBe('verwijderd-'.$record->getKey().'@verwijderd.invalid')
        ->and($tombstone?->password)->toBeNull();

    // The old address is nobody's: a reset for it is answered like an unknown address.
    expect(app(Accounts::class)->find('anna@example.com'))->toBeNull();
    expect(Auth::guard('trainee')->attempt(['email' => 'anna@example.com', 'password' => 'een-heel-lang-wachtwoord']))
        ->toBeFalse();
});

it('refuses a delete whose typed address does not match, and keeps the trainee', function (): void {
    $learner = aTrainee('anna@example.com');
    $record = TraineeRecord::query()->findOrFail((string) $learner->getKey());

    removeTraineeThroughThePanel($record, 'deleteAccount', 'bram@example.com')
        ->assertNotified(Notification::make()
            ->title(__('errors.removal_confirmation_mismatch'))
            ->body('removal_confirmation_mismatch')
            ->danger());

    expect($record->refresh()->deleted_at)->toBeNull()
        ->and($record->revoked_at)->toBeNull()
        ->and($record->name)->toBe('Anna de Vries');
});
