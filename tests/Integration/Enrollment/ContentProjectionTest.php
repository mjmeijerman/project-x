<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Vakproef\Catalog\Application\Command\AddLesson;
use Vakproef\Catalog\Application\Command\AuthorQuestion;
use Vakproef\Catalog\Application\Command\ConfigureExam;
use Vakproef\Catalog\Application\Command\CreateCourse;
use Vakproef\Catalog\Application\Command\SetContentTranslation;
use Vakproef\Catalog\Application\Command\SetLessonDetail;
use Vakproef\Enrollment\Application\Query\LessonMaterial;
use Vakproef\Enrollment\Application\Query\ReadCourseMaterial;
use Vakproef\Enrollment\Application\Query\ReadQuiz;
use Vakproef\Enrollment\Domain\Quiz\QuizCatalog;
use Vakproef\Shared\Application\CommandBus;
use Vakproef\Shared\Domain\Id;

/*
 * The other half of the boundary: the text and the question sets travel as events too,
 * so the learner page is built from Enrollment's own tables and never reaches into
 * Catalog for a body or an answer key.
 */

beforeEach(function (): void {
    emptyCatalogSchema();
    emptyEnrollmentSchema();
});

function writeCatalogContent(Id $courseId, Id $lessonId): void
{
    $commands = app(CommandBus::class);

    $commands->dispatch(new CreateCourse($courseId, 'BLS-2026', 'Basic life support', at('2026-01-01 09:00:00')));
    $commands->dispatch(new AddLesson($courseId, $lessonId, 'Hands only'));

    foreach (['nl' => 'Inhoud van de les.', 'en' => 'Content of the lesson.'] as $locale => $body) {
        foreach (['title' => ucfirst($locale).' titel', 'body' => $body] as $field => $value) {
            $commands->dispatch(new SetContentTranslation($courseId, 'lesson', $lessonId, $field, $locale, $value));
        }
    }

    foreach (['nl' => 'Een cursus.', 'en' => 'A course.'] as $locale => $summary) {
        $commands->dispatch(new SetContentTranslation($courseId, 'course', $courseId, 'summary', $locale, $summary));
    }

    $commands->dispatch(new SetLessonDetail($courseId, $lessonId, 25));
}

it('projects the text of a course and its lessons into the enrollment schema', function (): void {
    $courseId = uuid(1);
    $lessonId = uuid(10);

    writeCatalogContent($courseId, $lessonId);

    expect(DB::connection('enrollment')->table('enrollment_lesson_content')->count())->toBe(0);

    expect(Artisan::call('catalog:outbox:relay'))->toBe(0);

    $row = DB::connection('enrollment')->table('enrollment_lesson_content')->first();

    expect($row)->not->toBeNull()
        ->and(json_decode((string) $row?->body, true))->toEqual(['nl' => 'Inhoud van de les.', 'en' => 'Content of the lesson.'])
        ->and((int) $row?->minutes)->toBe(25)
        ->and(DB::connection('enrollment')->table('enrollment_course_content')->count())->toBe(1);

    // What the learner page reads, in the language the trainee chose, with Dutch as the
    // floor rather than an empty paragraph.
    $material = app(ReadCourseMaterial::class)->course($courseId, 'Basic life support', [$lessonId->toString() => 'Hands only'], 'en');

    expect($material->summary)->toBe('A course.')
        ->and($material->lesson($lessonId->toString()))->toBeInstanceOf(LessonMaterial::class)
        ->and($material->lesson($lessonId->toString())?->body)->toBe('Content of the lesson.')
        ->and($material->lesson($lessonId->toString())?->minutes)->toBe(25);
});

it('projects a question set with its answer key, and publishes it as read models without one', function (): void {
    $courseId = uuid(1);
    $lessonId = uuid(10);

    writeCatalogContent($courseId, $lessonId);

    $bus = app(CommandBus::class);
    $bus->dispatch(new AuthorQuestion(
        $courseId,
        'lesson',
        $lessonId,
        uuid(500),
        ['nl' => 'Wat is de eerste stap?', 'en' => 'What is the first step?'],
        ['nl' => 'Eerst de veiligheid.', 'en' => 'Safety first.'],
        [
            ['option_id' => uuid(501)->toString(), 'label' => ['nl' => 'Veiligheid', 'en' => 'Safety'], 'correct' => true],
            ['option_id' => uuid(502)->toString(), 'label' => ['nl' => 'Reanimeren', 'en' => 'Resuscitate'], 'correct' => false],
        ],
    ));
    $bus->dispatch(new ConfigureExam($courseId, 70));

    Artisan::call('catalog:outbox:relay');

    $catalog = app(QuizCatalog::class);
    $quiz = $catalog->lessonQuiz($courseId, $lessonId);
    $exam = $catalog->finalExam($courseId);

    expect($quiz)->not->toBeNull()
        ->and($quiz?->questions())->toHaveCount(1)
        ->and($quiz?->answerKey())->toBe([uuid(500)->toString() => uuid(501)->toString()])
        ->and($quiz?->passMark())->toBeNull()
        ->and($exam)->not->toBeNull()
        ->and($exam?->passMark())->toBe(70);

    $read = app(ReadQuiz::class)->lessonQuiz(uuid(3), $courseId, $lessonId, 'en');
    $question = $read?->questions[0];

    expect($question?->prompt)->toBe('What is the first step?')
        ->and($question?->options)->toHaveCount(2)
        ->and($question?->options[0]->label)->toBe('Safety');
});

it('applies a re-delivered text event once', function (): void {
    $courseId = uuid(1);
    $lessonId = uuid(10);

    writeCatalogContent($courseId, $lessonId);
    Artisan::call('catalog:outbox:relay');

    $before = DB::connection('enrollment')->table('enrollment_lesson_content')->firstOrFail();
    $processed = DB::connection('enrollment')->table('processed_events')->count();

    // Every message is delivered a second time: an event id applies once, so nothing moves.
    DB::connection('catalog')->table('catalog_outbox_messages')->update(['status' => 'pending', 'attempts' => 0]);
    expect(Artisan::call('catalog:outbox:relay'))->toBe(0);

    $after = DB::connection('enrollment')->table('enrollment_lesson_content')->firstOrFail();

    expect(DB::connection('enrollment')->table('enrollment_lesson_content')->count())->toBe(1)
        ->and(DB::connection('enrollment')->table('processed_events')->count())->toBe($processed)
        ->and($after->source_event_id)->toBe($before->source_event_id)
        ->and($after->updated_at)->toBe($before->updated_at);
});
