<?php

declare(strict_types=1);

use App\Filament\Resources\CourseResource\Pages\ListCourses;
use App\Models\AdminUser;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;

/*
 * The panel's writes are intent events, so the panel's writes end up in the outbox
 * like every other write. These tests assert the fact, not the click: the row
 * exists, the status changed, and a fact event was recorded for the consumers.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyCatalogSchema();
    emptyEnrollmentSchema();

    Filament::setCurrentPanel('admin');
});

function createCourseThroughThePanel(AdminUser $admin): string
{
    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('create')->table(), data: ['code' => 'EHBO-1', 'title_nl' => 'EHBO voor de praktijk', 'title_en' => 'First aid in practice'])
        ->assertHasNoActionErrors();

    return (string) CourseRecord::query()->where('code', 'EHBO-1')->value('id');
}

it('creates a course through the intent event and records the fact', function (): void {
    $id = createCourseThroughThePanel(anAdmin());

    expect(CourseRecord::query()->find($id))->not->toBeNull()
        ->and(DB::connection('catalog')->table('catalog_outbox_messages')->pluck('event_name'))
        ->toContain('catalog.course_drafted');
});

it('publishes a course through the intent event', function (): void {
    $admin = anAdmin();
    $id = createCourseThroughThePanel($admin);
    $course = CourseRecord::query()->findOrFail($id);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('addLesson')->table($course), data: ['title' => 'Reanimatie'])
        ->assertHasNoActionErrors();

    seedCourseContent($id);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('publish')->table($course))
        ->assertHasNoActionErrors();

    expect(CourseRecord::query()->find($id)?->status)->toBe('published')
        ->and(DB::connection('catalog')->table('catalog_outbox_messages')->pluck('event_name'))
        ->toContain('catalog.course_published');
});

it('archives a course through the intent event', function (): void {
    $admin = anAdmin();
    $id = createCourseThroughThePanel($admin);
    $course = CourseRecord::query()->findOrFail($id);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('archive')->table($course))
        ->assertHasNoActionErrors();

    expect(CourseRecord::query()->find($id)?->status)->toBe('archived');
});

it('adds a lesson through the intent event', function (): void {
    $admin = anAdmin();
    $id = createCourseThroughThePanel($admin);
    $course = CourseRecord::query()->findOrFail($id);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('addLesson')->table($course), data: ['title' => 'Reanimatie'])
        ->assertHasNoActionErrors();

    expect(DB::connection('catalog')->table('course_lessons')->where('course_id', $id)->pluck('title'))
        ->toContain('Reanimatie');
});
