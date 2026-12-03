<?php

declare(strict_types=1);

use Vakproef\Catalog\Domain\Content\TranslatedText;
use Vakproef\Catalog\Domain\Event\ContentTranslated;
use Vakproef\Catalog\Domain\Event\ContentTranslationRequested;
use Vakproef\Catalog\Domain\Event\ExamConfiguredRequested;
use Vakproef\Catalog\Domain\Event\LessonDetailed;
use Vakproef\Catalog\Domain\Event\LessonDetailRequested;
use Vakproef\Catalog\Domain\Event\QuestionAuthoredRequested;
use Vakproef\Catalog\Domain\Event\QuestionRemovalRequested;
use Vakproef\Catalog\Domain\Event\QuestionSetChanged;
use Vakproef\Catalog\Domain\Event\QuestionSetPayload;
use Vakproef\Catalog\Domain\Event\QuestionsReorderedRequested;
use Vakproef\Catalog\Domain\Quiz\Option;
use Vakproef\Catalog\Domain\Quiz\PassMark;
use Vakproef\Catalog\Domain\Quiz\Question;
use Vakproef\Catalog\Domain\Quiz\SetOwner;

/*
 * The content and quiz events are the API the Enrollment projection reads, so every key is
 * pinned here: a rename in a payload is a broken learner page three contexts away.
 */

function dutchText(string $locale = 'nl'): TranslatedText
{
    return TranslatedText::of($locale === 'nl' ? ['nl' => 'Wat is routing?', 'en' => 'What is routing?'] : ['en' => 'What is routing?']);
}

/**
 * @return list<Option>
 */
function threeOptions(): array
{
    return [
        new Option(uuid(20), 1, TranslatedText::of(['nl' => 'Een', 'en' => 'One']), true),
        new Option(uuid(21), 2, TranslatedText::of(['nl' => 'Twee', 'en' => 'Two']), false),
        new Option(uuid(22), 3, TranslatedText::of(['nl' => 'Drie', 'en' => 'Three']), false),
    ];
}

it('describes a translation request and the fact that carries every locale', function (): void {
    $request = new ContentTranslationRequested(
        uuid(90),
        at('2026-01-01 09:00:00'),
        uuid(1),
        'lesson',
        uuid(10),
        'body',
        'en',
        'Thirty compressions.',
    );

    expect($request->eventName())->toBe('catalog.content_translation_requested')
        ->and($request->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($request->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($request->courseId()->equals(uuid(1)))->toBeTrue()
        ->and($request->payload())->toMatchArray([
            'course_id' => uuid(1)->toString(),
            'entity_type' => 'lesson',
            'entity_id' => uuid(10)->toString(),
            'field' => 'body',
            'locale' => 'en',
            'value' => 'Thirty compressions.',
        ]);

    $fact = new ContentTranslated(
        uuid(91),
        at('2026-01-01 09:10:00'),
        uuid(1),
        'lesson',
        uuid(10),
        'body',
        ['nl' => 'Dertig keer drukken.', 'en' => 'Thirty compressions.'],
    );

    expect($fact->eventName())->toBe('catalog.content_translated')
        ->and($fact->payload())->toBe([
            'course_id' => uuid(1)->toString(),
            'entity_type' => 'lesson',
            'entity_id' => uuid(10)->toString(),
            'field' => 'body',
            'translations' => ['nl' => 'Dertig keer drukken.', 'en' => 'Thirty compressions.'],
            'occurred_at' => '2026-01-01T09:10:00+00:00',
        ]);
});

it('describes a lesson duration as an intent and as a fact', function (): void {
    $request = new LessonDetailRequested(uuid(90), at('2026-01-01 09:00:00'), uuid(1), uuid(10), 45);

    expect($request->eventName())->toBe('catalog.lesson_detail_requested')
        ->and($request->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($request->payload())->toBe([
            'course_id' => uuid(1)->toString(),
            'lesson_id' => uuid(10)->toString(),
            'minutes' => 45,
            'occurred_at' => '2026-01-01T09:00:00+00:00',
        ]);

    $fact = new LessonDetailed(uuid(91), at('2026-01-01 09:00:00'), uuid(1), uuid(10), 45);

    expect($fact->eventName())->toBe('catalog.lesson_detailed')
        ->and($fact->payload())->toBe($request->payload());
});

it('describes an authored question with its options and the correct one', function (): void {
    $event = new QuestionAuthoredRequested(
        uuid(90),
        at('2026-01-01 09:00:00'),
        uuid(1),
        SetOwner::LESSON,
        uuid(10),
        uuid(5),
        ['nl' => 'Wat is routing?', 'en' => 'What is routing?'],
        ['nl' => 'Een route koppelt een url aan code.', 'en' => 'A route maps a url to code.'],
        [
            ['option_id' => uuid(20)->toString(), 'label' => ['nl' => 'Een', 'en' => 'One'], 'correct' => true],
            ['option_id' => uuid(21)->toString(), 'label' => ['nl' => 'Twee', 'en' => 'Two'], 'correct' => false],
        ],
    );

    expect($event->eventName())->toBe('catalog.question_authored_requested')
        ->and($event->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($event->courseId()->equals(uuid(1)))->toBeTrue()
        ->and($event->ownerType())->toBe('lesson')
        ->and($event->ownerId()->equals(uuid(10)))->toBeTrue()
        ->and($event->questionId()->equals(uuid(5)))->toBeTrue()
        ->and($event->prompt())->toBe(['nl' => 'Wat is routing?', 'en' => 'What is routing?'])
        ->and($event->explanation()['nl'])->toBe('Een route koppelt een url aan code.')
        ->and($event->options())->toHaveCount(2)
        ->and($event->payload()['options'][0]['correct'])->toBeTrue();
});

it('describes a reorder and an exam pass mark as intents', function (): void {
    $reorder = new QuestionsReorderedRequested(
        uuid(90),
        at('2026-01-01 09:00:00'),
        uuid(1),
        SetOwner::COURSE,
        uuid(1),
        [uuid(5), uuid(6)],
    );

    expect($reorder->eventName())->toBe('catalog.questions_reordered_requested')
        ->and($reorder->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($reorder->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($reorder->courseId()->equals(uuid(1)))->toBeTrue()
        ->and($reorder->ownerType())->toBe('course')
        ->and($reorder->ownerId()->equals(uuid(1)))->toBeTrue()
        ->and($reorder->questionIds())->toHaveCount(2)
        ->and($reorder->payload()['question_ids'])->toBe([uuid(5)->toString(), uuid(6)->toString()]);

    $exam = new ExamConfiguredRequested(uuid(91), at('2026-01-01 09:00:00'), uuid(1), 70);

    expect($exam->eventName())->toBe('catalog.exam_configured_requested')
        ->and($exam->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($exam->courseId()->equals(uuid(1)))->toBeTrue()
        ->and($exam->passMark())->toBe(70)
        ->and($exam->payload())->toBe([
            'course_id' => uuid(1)->toString(),
            'pass_mark' => 70,
            'occurred_at' => '2026-01-01T09:00:00+00:00',
        ]);
});

it('names the question to take out as an intent of its own', function (): void {
    $removal = new QuestionRemovalRequested(
        uuid(92),
        at('2026-01-01 09:00:00'),
        uuid(1),
        SetOwner::LESSON,
        uuid(10),
        uuid(5),
    );

    expect($removal->eventName())->toBe('catalog.question_removal_requested')
        ->and($removal->eventId()->equals(uuid(92)))->toBeTrue()
        ->and($removal->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($removal->courseId()->equals(uuid(1)))->toBeTrue()
        ->and($removal->ownerType())->toBe('lesson')
        ->and($removal->ownerId()->equals(uuid(10)))->toBeTrue()
        ->and($removal->questionId()->equals(uuid(5)))->toBeTrue()
        ->and($removal->payload())->toBe([
            'course_id' => uuid(1)->toString(),
            'owner_type' => 'lesson',
            'owner_id' => uuid(10)->toString(),
            'question_id' => uuid(5)->toString(),
            'occurred_at' => '2026-01-01T09:00:00+00:00',
        ]);
});

it('carries the whole set in the fact event, so one upsert is enough', function (): void {
    $question = new Question(uuid(5), 1, dutchText(), dutchText(), threeOptions());

    $changed = new QuestionSetChanged(
        uuid(90),
        at('2026-01-01 09:00:00'),
        uuid(1),
        uuid(7),
        SetOwner::exam(uuid(1)),
        [$question],
        PassMark::ofPercent(70),
        3,
    );

    $snapshot = QuestionSetPayload::snapshot(uuid(7), uuid(1), SetOwner::exam(uuid(1)), [$question], PassMark::ofPercent(70), 3);

    expect($changed->eventName())->toBe('catalog.question_set_changed')
        ->and($changed->eventId()->equals(uuid(90)))->toBeTrue()
        ->and($changed->occurredAt())->toEqual(at('2026-01-01 09:00:00'))
        ->and($changed->payload())->toBe([...$snapshot, 'occurred_at' => '2026-01-01T09:00:00+00:00'])
        ->and($snapshot['questions'][0]['correct_option_id'])->toBe(uuid(20)->toString())
        ->and($snapshot['pass_mark'])->toBe(70)
        ->and($snapshot['version'])->toBe(3);
});
