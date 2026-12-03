<?php

declare(strict_types=1);

use App\Filament\Resources\CourseResource\Pages\ViewCourse;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Vakproef\Catalog\Infrastructure\Persistence\CourseLessonRecord;
use Vakproef\Catalog\Infrastructure\Persistence\CourseRecord;

/*
 * Everything a learner reads is authored in the panel, per locale, and every write is an
 * intent event. These tests go through the page an admin actually uses, then read the
 * result the way the seed and the learner do.
 */

beforeEach(function (): void {
    emptySharedSchema();
    emptyCatalogSchema();
    emptyEnrollmentSchema();

    Filament::setCurrentPanel('admin');
});

function panelCourse(string $code = 'EHBO-1'): CourseRecord
{
    DB::connection('catalog')->table('courses')->insert([
        'id' => uuid(1)->toString(),
        'code' => $code,
        'title' => 'EHBO voor de praktijk',
        'status' => 'draft',
        'version' => 1,
        'created_at' => '2026-01-01 09:00:00',
    ]);

    return CourseRecord::query()->findOrFail(uuid(1)->toString());
}

it('writes the course text in both languages through the panel', function (): void {
    $admin = anAdmin();
    $course = panelCourse();

    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('courseContent', data: [
            'title_nl' => 'EHBO voor de praktijk',
            'summary_nl' => 'Leer reanimeren.',
            'title_en' => 'First aid in practice',
            'summary_en' => 'Learn to resuscitate.',
        ])
        ->assertHasNoActionErrors();

    expect(DB::connection('catalog')->table('catalog_translations')
        ->where('entity_type', 'course')
        ->where('entity_id', $course->id)
        ->count())->toBe(4)
        ->and(DB::connection('catalog')->table('catalog_outbox_messages')->pluck('event_name'))
        ->toContain('catalog.content_translated');
});

it('writes a lesson body, its duration, and keeps the lesson list in step', function (): void {
    $admin = anAdmin();
    $course = panelCourse();

    DB::connection('catalog')->table('course_lessons')->insert([
        'id' => uuid(10)->toString(),
        'course_id' => $course->id,
        'title' => 'Reanimatie',
        'position' => 1,
    ]);

    $lesson = CourseLessonRecord::query()->findOrFail(uuid(10)->toString());

    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('lessonContent', data: [
            'lesson_id' => $lesson->id,
            'title_nl' => 'Reanimatie',
            'body_nl' => 'Dertig keer drukken, twee keer beademen.',
            'title_en' => 'Resuscitation',
            'body_en' => 'Thirty compressions, two breaths.',
            'minutes' => 25,
        ])
        ->assertHasNoActionErrors();

    $bodies = DB::connection('catalog')->table('catalog_translations')
        ->where('entity_type', 'lesson')
        ->where('entity_id', $lesson->id)
        ->where('field', 'body')
        ->pluck('value', 'locale');

    expect($bodies)->toHaveCount(2)
        ->and((string) $bodies['nl'])->toBe('Dertig keer drukken, twee keer beademen.')
        ->and((int) DB::connection('catalog')->table('course_lessons')->where('id', $lesson->id)->value('minutes'))->toBe(25);
});

it('refuses a blank translation instead of storing an empty body', function (): void {
    $admin = anAdmin();
    $course = panelCourse();

    Livewire::actingAs($admin, 'admin')
        ->test(ViewCourse::class, ['record' => $course->id])
        ->callAction('courseContent', data: [
            'title_nl' => 'EHBO voor de praktijk',
            'summary_nl' => '   ',
            'title_en' => 'First aid in practice',
            'summary_en' => 'Learn to resuscitate.',
        ])
        ->assertHasActionErrors(['summary_nl']);

    // The domain refuses a blank value, so the refusal names the field and no summary in
    // Dutch is stored - a course cannot be half-written in a language nobody typed.
    expect(DB::connection('catalog')->table('catalog_translations')
        ->where('entity_id', $course->id)
        ->where('field', 'summary')
        ->where('locale', 'nl')
        ->count())->toBe(0);
});
