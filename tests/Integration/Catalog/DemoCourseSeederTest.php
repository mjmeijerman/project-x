<?php

declare(strict_types=1);

use Database\Seeders\DemoCourseSeeder;
use Illuminate\Support\Facades\DB;
use Vakproef\Shared\Application\EventDispatcher;
use Vakproef\Shared\Domain\Translation\Locale;

/*
 * The demo course is content, so the test that matters is the one about the content:
 * every lesson has a body in both locales, every lesson has questions, the exam has
 * twenty, and a second run changes nothing.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptyEnrollmentSchema();
    emptyCertificationSchema();
    emptySharedSchema();
});

function seedDemoCourse(): void
{
    app(DemoCourseSeeder::class)->run(app(EventDispatcher::class));
}

/**
 * @return array<string, int>
 */
function catalogCounts(): array
{
    $catalog = DB::connection('catalog');

    return [
        'courses' => $catalog->table('courses')->count(),
        'lessons' => $catalog->table('course_lessons')->count(),
        'translations' => $catalog->table('catalog_translations')->count(),
        'question_sets' => $catalog->table('catalog_question_sets')->count(),
        'questions' => $catalog->table('catalog_questions')->count(),
        'options' => $catalog->table('catalog_question_options')->count(),
        'outbox' => $catalog->table('catalog_outbox_messages')->count(),
    ];
}

it('seeds the demo course with a quiz per lesson and a bilingual exam', function (): void {
    seedDemoCourse();

    $catalog = DB::connection('catalog');
    $course = $catalog->table('courses')->firstOrFail();

    expect($course->status)->toBe('published')
        ->and($catalog->table('course_lessons')->count())->toBe(20)
        ->and($catalog->table('catalog_question_sets')->where('owner_type', 'lesson')->count())->toBe(20)
        ->and($catalog->table('catalog_question_sets')->where('owner_type', 'course')->count())->toBe(1)
        ->and($catalog->table('catalog_questions')->count())->toBe(80);

    $exam = $catalog->table('catalog_question_sets')->where('owner_type', 'course')->firstOrFail();

    expect((int) $exam->pass_mark)->toBe(70)
        ->and($catalog->table('catalog_questions')->where('set_id', $exam->id)->count())->toBe(20);

    foreach ($catalog->table('course_lessons')->get() as $lesson) {
        expect((int) $lesson->minutes)->toBeGreaterThan(0);
    }
});

it('gives every lesson body, title and questions in both locales', function (): void {
    seedDemoCourse();

    $catalog = DB::connection('catalog');
    $ids = $catalog->table('courses')->pluck('id')->merge($catalog->table('course_lessons')->pluck('id'));

    foreach ($ids as $id) {
        foreach (['title'] as $field) {
            foreach (Locale::SHIPPED as $locale) {
                expect($catalog->table('catalog_translations')->where('entity_id', $id)->where('field', $field)->where('locale', $locale)->value('value'))
                    ->toBeString()
                    ->not->toBe('');
            }
        }
    }

    $lessonBodies = $catalog->table('catalog_translations')->where('entity_type', 'lesson')->where('field', 'body')->get();

    expect($lessonBodies)->toHaveCount(40)
        ->and($lessonBodies->pluck('locale')->unique()->sort()->values()->all())->toBe(['en', 'nl']);

    // Every question, and every option of it, is complete in both locales: that is what the
    // publication rule checks, and a half-translated course never reaches a learner.
    $questions = $catalog->table('catalog_questions')->pluck('id');
    $options = $catalog->table('catalog_question_options')->pluck('id');

    expect($catalog->table('catalog_translations')->whereIn('entity_id', $questions)->count())->toBe($questions->count() * 4)
        ->and($catalog->table('catalog_translations')->whereIn('entity_id', $options)->count())->toBe($options->count() * 2);
});

it('seeds the same rows when it runs twice', function (): void {
    seedDemoCourse();
    $first = catalogCounts();

    seedDemoCourse();
    $second = catalogCounts();

    expect($second)->toBe($first)
        ->and(DB::connection('catalog')->table('courses')->count())->toBe(1);
});
