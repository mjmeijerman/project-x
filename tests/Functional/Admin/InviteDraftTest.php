<?php

declare(strict_types=1);

use App\Filament\Resources\CourseResource\Pages\ListCourses;
use App\Filament\Support\CourseRules;
use App\Models\AdminUser;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Trainee\Infrastructure\Mail\InvitationMail;

/*
 * Inviting somebody to a course takes a seat in it, and a draft course has no seat to
 * give. The invitation used to be mailed and the seat refused afterwards, so the operator
 * read a stack trace after the mail had already left.
 *
 * What these tests hold: the button is off and says why, and a page drawn before the
 * course went back to draft cannot get around the rule - that refusal is a notification,
 * and it is still before any write.
 */

beforeEach(function (): void {
    emptyTraineeSchema();
    emptySharedSchema();
    emptyCatalogSchema();
    emptyEnrollmentSchema();

    Filament::setCurrentPanel('admin');

    Mail::fake();
});

function draftCourseThroughThePanel(AdminUser $admin): CourseRecord
{
    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('create')->table(), data: ['code' => 'EHBO-1', 'title_nl' => 'EHBO voor de praktijk', 'title_en' => 'First aid in practice'])
        ->assertHasNoActionErrors();

    $course = CourseRecord::query()->findOrFail((string) CourseRecord::query()->where('code', 'EHBO-1')->value('id'));

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('addLesson')->table($course), data: ['title' => 'Reanimatie'])
        ->assertHasNoActionErrors();

    return $course->refresh();
}

it('offers no invitation on a draft course, and says on the button what it needs', function (): void {
    $admin = anAdmin();
    $course = draftCourseThroughThePanel($admin);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->assertActionVisible(TestAction::make('invite')->table($course))
        ->assertActionDisabled(TestAction::make('invite')->table($course));

    // The reason is one line, on the action, in Dutch, and it says what to do about it.
    expect(__('catalog.invite_needs_published'))->toBe('Publiceer de cursus om deelnemers uit te nodigen');

    expect(DB::connection('trainee')->table('trainees')->count())->toBe(0)
        ->and(DB::connection('enrollment')->table('enrollments')->count())->toBe(0);

    Mail::assertNotSent(InvitationMail::class);
});

it('asks the aggregate, not the row the page was drawn with', function (): void {
    $admin = anAdmin();
    $course = draftCourseThroughThePanel($admin);
    seedCourseContent($course->id);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('publish')->table($course))
        ->assertHasNoActionErrors();

    $published = $course->refresh();

    expect(app(CourseRules::class)->canInvite($published))->toBeTrue();

    // The same row, after somebody else took the course down: the answer comes from the
    // store, so the action is off on the next click even though this model still says
    // "published". The aggregate is what decides, which is what makes the button and the
    // refusal unable to disagree.
    DB::connection('catalog')->table('courses')->where('id', $published->id)->update(['status' => 'draft', 'version' => (int) $published->version + 1]);

    expect(app(CourseRules::class)->canInvite($published))->toBeFalse();
});

it('turns a refused reservation into a notification instead of a 500', function (): void {
    $admin = anAdmin();
    $course = draftCourseThroughThePanel($admin);
    seedCourseContent($course->id);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('publish')->table($course))
        ->assertHasNoActionErrors();

    // No catalog relay: Enrollment has never heard of this course, so the seat cannot be
    // taken. Before this guard the panel answered with a 409 stack trace *after* the
    // invitation had been mailed; now the refusal is a sentence and the operator knows
    // the mail went out for a seat that does not exist yet.
    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('invite')->table($course->refresh()), data: ['name' => 'Anna de Vries', 'email' => 'anna@example.com'])
        ->assertHasNoActionErrors();

    Notification::assertNotified(
        Notification::make()
            ->danger()
            ->title('Deze cursus is nog niet gepubliceerd, dus je kunt je er niet voor inschrijven.')
            ->body('course_not_published'),
    );

    expect(DB::connection('enrollment')->table('enrollments')->count())->toBe(0);

    Mail::assertSent(InvitationMail::class, 1);
});

it('mails once and reserves one seat once the course is published', function (): void {
    $admin = anAdmin();
    $course = draftCourseThroughThePanel($admin);

    seedCourseContent($course->id);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('publish')->table($course))
        ->assertHasNoActionErrors();

    // The curriculum has to reach Enrollment before a seat can be taken in it.
    Artisan::call('catalog:outbox:relay');

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('invite')->table($course->refresh()), data: ['name' => 'Anna de Vries', 'email' => 'anna@example.com'])
        ->assertHasNoActionErrors();

    Mail::assertSent(InvitationMail::class, 1);

    expect(DB::connection('trainee')->table('trainees')->count())->toBe(1)
        ->and(DB::connection('enrollment')->table('enrollments')->count())->toBe(1);
});
