<?php

declare(strict_types=1);

use App\Filament\Resources\CourseResource\Pages\ListCourses;
use App\Models\AdminUser;
use Credentia\Catalog\Infrastructure\Persistence\CourseRecord;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
 * A lesson that is added and then invisible makes the panel unusable. Both pages read
 * the curriculum over the catalog connection: the list counts it, the course page
 * lists it in the aggregate's order.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyCatalogSchema();
    emptyEnrollmentSchema();

    app()->setLocale('nl');
    Filament::setCurrentPanel('admin');
});

function courseWithTwoLessons(AdminUser $admin): string
{
    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('create')->table(), data: ['code' => 'EHBO-1', 'title' => 'EHBO voor de praktijk'])
        ->assertHasNoActionErrors();

    $courseId = (string) CourseRecord::query()->where('code', 'EHBO-1')->value('id');

    foreach (['Reanimatie', 'Reanimeren bij kinderen'] as $title) {
        Livewire::actingAs($admin, 'admin')
            ->test(ListCourses::class)
            ->callAction(TestAction::make('addLesson')->table(CourseRecord::query()->findOrFail($courseId)), data: ['title' => $title])
            ->assertHasNoActionErrors();
    }

    return $courseId;
}

it('shows the lessons of a course, in order, with their position and title', function (): void {
    $admin = anAdmin();
    $courseId = courseWithTwoLessons($admin);

    $this->actingAs($admin, 'admin')
        ->get('/admin/courses/'.$courseId)
        ->assertOk()
        ->assertSeeText('Lessen')
        ->assertSeeText('Volgorde')
        ->assertSeeTextInOrder(['1', 'Reanimatie', '2', 'Reanimeren bij kinderen'])
        ->assertDontSeeText('Deze cursus heeft nog geen lessen.');
});

it('counts the lessons of every course in the list, from the catalog connection', function (): void {
    $admin = anAdmin();
    $courseId = courseWithTwoLessons($admin);

    $lessons = DB::connection('catalog')->table('course_lessons')->where('course_id', $courseId)->count();

    expect($lessons)->toBe(2);

    $this->actingAs($admin, 'admin')
        ->get('/admin/courses')
        ->assertOk()
        ->assertSeeText('Lessen')
        ->assertSeeTextInOrder(['EHBO-1', (string) $lessons]);
});
