<?php

declare(strict_types=1);

use App\Filament\Resources\CourseResource\Pages\ListCourses;
use App\Filament\Resources\CourseResource\Pages\ViewCourse;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;
use Vakproef\Shared\Domain\Id;

/*
 * Two titles, and a refusal a person can act on.
 *
 * The operator's report: "publiceren van een cursus lijkt op dit moment niet te werken".
 * It worked; it refused, because the create form asked for one title and the aggregate
 * wants one per language. So the form asks twice now, the list shows the title for the
 * reader's language, and the refusal names the language instead of an entity id.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptySharedSchema();

    Filament::setCurrentPanel('admin');
});

it('publishes a course whose title was typed in both languages', function (): void {
    $admin = anAdmin();

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('create')->table(), data: [
            'code' => 'EHBO-1',
            'title_nl' => 'EHBO voor de praktijk',
            'title_en' => 'First aid in practice',
        ])
        ->assertHasNoActionErrors();

    $course = CourseRecord::query()->where('code', 'EHBO-1')->firstOrFail();

    // Two titles went in, so two came out: the list shows the one for the panel's
    // language, not whichever one happens to sit in the course's own column.
    Livewire::actingAs($admin, 'admin')->test(ListCourses::class)->assertSee('EHBO voor de praktijk');

    app()->setLocale('en');

    Livewire::actingAs($admin, 'admin')->test(ListCourses::class)->assertSee('First aid in practice');

    app()->setLocale('nl');

    // The form that writes the text opens on what the list shows: the same store, so the
    // admin can never retype a title into a second, disagreeing place.
    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->mountAction('courseContent')
        ->assertSchemaStateSet([
            'title_nl' => 'EHBO voor de praktijk',
            'title_en' => 'First aid in practice',
        ]);

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('addLesson')->table($course), data: ['title' => 'Reanimatie'])
        ->assertHasNoActionErrors();

    $lessonId = Id::fromString((string) DB::connection('catalog')->table('course_lessons')->value('id'));

    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('courseContent', data: [
            'title_nl' => 'EHBO voor de praktijk',
            'summary_nl' => 'Leer reanimeren in twee uur.',
            'title_en' => 'First aid in practice',
            'summary_en' => 'Learn to resuscitate in two hours.',
        ])
        ->assertHasNoActionErrors();

    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('lessonContent', data: [
            'lesson_id' => $lessonId->toString(),
            'title_nl' => 'Reanimatie',
            'body_nl' => 'De inhoud van de les.',
            'title_en' => 'Resuscitation',
            'body_en' => 'The body of the lesson.',
            'minutes' => 15,
        ])
        ->assertHasNoActionErrors();

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('publish')->table($course))
        ->assertHasNoActionErrors();

    expect((string) DB::connection('catalog')->table('courses')->where('id', $course->id)->value('status'))->toBe('published');
});

it('refuses to publish without an English title, in a sentence that says which title', function (): void {
    $admin = anAdmin();

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('create')->table(), data: [
            'code' => 'EHBO-2',
            'title_nl' => 'EHBO voor de praktijk',
        ])
        ->assertHasNoActionErrors();

    $course = CourseRecord::query()->where('code', 'EHBO-2')->firstOrFail();

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('addLesson')->table($course), data: ['title' => 'Reanimatie'])
        ->assertHasNoActionErrors();

    Livewire::actingAs($admin, 'admin')
        ->test(ListCourses::class)
        ->callAction(TestAction::make('publish')->table($course));

    // The sentence the spec asks for, word for word: field, language, and no id.
    Notification::assertNotified('Deze cursus heeft nog geen titel in het Engels.');

    expect((string) DB::connection('catalog')->table('courses')->where('id', $course->id)->value('status'))->toBe('draft');
});
