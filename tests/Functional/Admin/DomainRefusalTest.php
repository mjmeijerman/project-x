<?php

declare(strict_types=1);

use App\Filament\Resources\CourseResource\Pages\ListCourses;
use App\Filament\Support\DomainRefusal;
use App\Models\AdminUser;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Vakproef\Catalog\Domain\Event\CoursePublicationRequested;
use Vakproef\Catalog\Domain\Event\LessonAdditionRequested;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Id;

/*
 * Two answers to one rule: the panel does not offer an action the aggregate would
 * refuse, and a page that is already open when the state moves still gets a readable
 * sentence instead of a stack trace.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyCatalogSchema();
    emptyEnrollmentSchema();

    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

function draftCourse(AdminUser $admin, string $code = 'EHBO-1'): string
{
    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('create')->table(), data: ['code' => $code, 'title_nl' => 'EHBO voor de praktijk', 'title_en' => 'First aid in practice'])
        ->assertHasNoActionErrors();

    return (string) CourseRecord::query()->where('code', $code)->value('id');
}

function addLessonThroughThePanel(AdminUser $admin, string $courseId, string $title): void
{
    $course = CourseRecord::query()->findOrFail($courseId);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('addLesson')->table($course), data: ['title' => $title])
        ->assertHasNoActionErrors();
}

it('does not offer publish on a course without lessons, and answers a forced publish with a sentence', function (): void {
    $admin = anAdmin();
    $courseId = draftCourse($admin);
    $course = CourseRecord::query()->findOrFail($courseId);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->assertActionVisible(TestAction::make('addLesson')->table($course))
        ->assertActionVisible(TestAction::make('archive')->table($course))
        ->assertActionHidden(TestAction::make('publish')->table($course));

    // The race hiding cannot cover: the page was rendered, someone else is slower.
    DomainRefusal::guard(fn () => app(EventDispatcher::class)->dispatch(
        new CoursePublicationRequested(Id::generate(), new DateTimeImmutable('now'), Id::fromString($courseId)),
    ));

    Notification::assertNotified(
        Notification::make()
            ->danger()
            ->title('Deze cursus heeft nog geen lessen, dus er valt niets te publiceren.')
            ->body('course_has_no_lessons'),
    );

    expect(CourseRecord::query()->find($courseId)?->status)->toBe('draft');

    $this->actingAs($admin, 'admin')->get('/admin/courses')->assertOk();
});

it('does not offer add-lesson on an archived course, and answers a forced addition with a sentence', function (): void {
    $admin = anAdmin();
    $courseId = draftCourse($admin);
    addLessonThroughThePanel($admin, $courseId, 'Reanimatie');
    seedCourseContent($courseId);

    $course = CourseRecord::query()->findOrFail($courseId);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('publish')->table($course))
        ->assertHasNoActionErrors();

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('archive')->table($course))
        ->assertHasNoActionErrors();

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->assertActionHidden(TestAction::make('addLesson')->table($course))
        ->assertActionHidden(TestAction::make('publish')->table($course))
        ->assertActionHidden(TestAction::make('archive')->table($course));

    DomainRefusal::guard(fn () => app(EventDispatcher::class)->dispatch(
        new LessonAdditionRequested(Id::generate(), new DateTimeImmutable('now'), Id::fromString($courseId), Id::generate(), 'Te laat'),
    ));

    Notification::assertNotified(
        Notification::make()
            ->danger()
            ->title('Deze cursus is gearchiveerd en kan niet meer worden gewijzigd.')
            ->body('archived_course_cannot_be_edited'),
    );

    expect(CourseRecord::query()->find($courseId)?->status)->toBe('archived')
        ->and(DB::connection('catalog')->table('course_lessons')->where('course_id', $courseId)->pluck('title')->all())
        ->toBe(['Reanimatie']);

    $this->actingAs($admin, 'admin')->get('/admin/courses/'.$courseId)->assertOk();
});

it('offers publish as soon as the course has a lesson', function (): void {
    $admin = anAdmin();
    $courseId = draftCourse($admin);
    addLessonThroughThePanel($admin, $courseId, 'Reanimatie');

    $course = CourseRecord::query()->findOrFail($courseId);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->assertActionVisible(TestAction::make('publish')->table($course));
});

it('keeps add-lesson available on a published course, and drops publish', function (): void {
    $admin = anAdmin();
    $courseId = draftCourse($admin);
    addLessonThroughThePanel($admin, $courseId, 'Reanimatie');
    seedCourseContent($courseId);

    $course = CourseRecord::query()->findOrFail($courseId);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('publish')->table($course))
        ->assertHasNoActionErrors();

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->assertActionVisible(TestAction::make('addLesson')->table($course))
        ->assertActionVisible(TestAction::make('archive')->table($course))
        ->assertActionHidden(TestAction::make('publish')->table($course));
});
