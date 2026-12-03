<?php

declare(strict_types=1);

use App\Filament\Resources\TraineeResource\Pages\ListTrainees;
use App\Models\TraineeUser;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Shared\Domain\Id;
use Vakproef\Trainee\Infrastructure\Persistence\TraineeRecord;

/*
 * Taking a course away from a trainee, from the panel to the page.
 *
 * Access is the enrollment and nothing else, so revoking it is not a flag on the
 * trainee and not a deleted row: the admin presses "revoke", one intent event goes out,
 * one command cancels the enrollment, and the page the trainee had open is a 404 on the
 * next request. The last assertion is the point of the whole test - the trainee is not
 * told the course is off limits, the course is simply not theirs any more.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
    emptyCatalogSchema();

    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)], [], 'published', 1, 'EHBO voor de praktijk');

    Filament::setCurrentPanel('admin');
});

/**
 * An enrolled trainee: the learner row the guard signs in, the enrollment that is the
 * access, and the two ids the panel shows in its table.
 *
 * @return array{record: TraineeRecord, learner: TraineeUser, enrollment: Id}
 */
function enrolForRevocation(): array
{
    $trainee = aTrainee();
    $learnerId = Id::fromString((string) $trainee->getKey());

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
        'learner' => $trainee,
        'enrollment' => $enrollment->id(),
    ];
}

it('cancels the enrollment from the panel, and the course page is a 404 on the next request', function (): void {
    ['record' => $record, 'learner' => $learner, 'enrollment' => $enrollmentId] = enrolForRevocation();
    $url = '/mijn-cursussen/'.uuid(2)->toString();

    $this->actingAs($learner, 'trainee')->get($url)->assertOk();

    Livewire::actingAs(anAdmin(), 'admin')
        ->test(ListTrainees::class)
        ->callAction(TestAction::make('revoke')->table($record))
        ->assertHasNoActionErrors();

    expect(DB::connection('enrollment')->table('enrollments')->where('id', $enrollmentId->toString())->value('status'))
        ->toBe('cancelled');

    // Not 403: a course that is not yours does not exist for you, and a stranger learns
    // nothing from the answer - not even that the course is there.
    $this->actingAs($learner, 'trainee')->get($url)->assertNotFound();
});

it('cancels one enrollment, not the course and not the other trainee', function (): void {
    ['record' => $record] = enrolForRevocation();

    // A second active trainee with an explicit id: the helper derives one from the
    // address, and two addresses can land on the same id in the same test.
    DB::connection('trainee')->table('trainees')->insert([
        'id' => uuid(77)->toString(),
        'name' => 'Bram Jansen',
        'email' => 'bram.jansen@example.com',
        'status' => 'active',
        'invited_at' => '2026-01-01 09:00:00',
        'activated_at' => '2026-01-01 10:00:00',
    ]);

    $bram = TraineeUser::query()->findOrFail(uuid(77)->toString());

    $brams = Enrollment::enroll(
        uuid(4),
        Id::fromString((string) $bram->getKey()),
        learnerName('Bram Jansen'),
        uuid(2),
        [uuid(10), uuid(11)],
        [],
        at('2026-01-01 09:00:00'),
    );

    app(EnrollmentRepository::class)->save($brams);
    $brams->pullEvents();

    Livewire::actingAs(anAdmin(), 'admin')
        ->test(ListTrainees::class)
        ->callAction(TestAction::make('revoke')->table($record))
        ->assertHasNoActionErrors();

    // The command cancels the id it was handed: the course is untouched, and the other
    // person still holds the seat they paid for, page and all.
    expect(DB::connection('enrollment')->table('enrollments')->where('id', $brams->id()->toString())->value('status'))
        ->toBe('active');

    $this->actingAs($bram, 'trainee')
        ->get('/mijn-cursussen/'.uuid(2)->toString())
        ->assertOk();
});
