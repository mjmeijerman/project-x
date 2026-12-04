<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Vakproef\Enrollment\Application\Query\ReadLessonChecklist;
use Vakproef\Enrollment\Domain\Checklist\ChecklistItemKey;
use Vakproef\Enrollment\Domain\ChecklistRepository;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentRepository;
use Vakproef\Enrollment\Domain\Event\LessonChecklistItemToggleRequested;
use Vakproef\Enrollment\Domain\Exception\LessonOutOfOrder;
use Vakproef\Shared\Application\EventDispatcher;

/*
 * A tick in MariaDB, read back the way the page reads it.
 *
 * The question this file answers is the one a trainee asks without knowing it: does my
 * tick stay on the sentence I ticked when the author edits around it? Ticks are keyed by
 * text, so yes - and the one thing that moves a tick is rewording that sentence.
 */

beforeEach(function (): void {
    emptyEnrollmentSchema();

    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], [], at('2026-01-01 09:00:00'));
    app(EnrollmentRepository::class)->save($enrollment);
});

function checklistRows(): int
{
    return DB::connection('enrollment')->table('lesson_checklist_items')->count();
}

function checklistFacts(): int
{
    return DB::connection('enrollment')->table('outbox_messages')
        ->where('event_name', 'enrollment.lesson_checklist_item_toggled')
        ->count();
}

function checklistBody(string $first = 'Handschoenen aantrekken'): string
{
    return "## Opdrachten\n\n- [ ] {$first}\n- [ ] De plek veilig stellen\n- [ ] 112 bellen";
}

function tickItem(string $text, bool $checked = true): void
{
    app(EventDispatcher::class)->dispatch(new LessonChecklistItemToggleRequested(
        uuid(90),
        at('2026-01-02 10:00:00'),
        uuid(1),
        uuid(10),
        ChecklistItemKey::fromText($text)->toString(),
        $checked,
    ));
}

it('keeps a tick on the sentence it was put on when an item is inserted above it', function (): void {
    tickItem('De plek veilig stellen');

    expect(checklistRows())->toBe(1);

    $view = app(ReadLessonChecklist::class)->for(uuid(1), uuid(10)->toString(), checklistBody('Nieuwe stap bovenaan'));

    // The tick is on "De plek veilig stellen" and stayed there: it moved down one place,
    // which is the whole reason an item is found by its text and not by its number.
    expect($view->items)->toHaveCount(3)
        ->and($view->items[0]->text)->toBe('Nieuwe stap bovenaan')
        ->and($view->items[0]->checked)->toBeFalse()
        ->and($view->items[1]->text)->toBe('De plek veilig stellen')
        ->and($view->items[1]->checked)->toBeTrue()
        ->and($view->items[2]->checked)->toBeFalse();
});

it('starts a reworded item unticked and leaves the row of the old text behind', function (): void {
    tickItem('De plek veilig stellen');

    $view = app(ReadLessonChecklist::class)->for(
        uuid(1),
        uuid(10)->toString(),
        "## Opdrachten\n\n- [ ] Handschoenen aantrekken\n- [ ] De plek veilig stellen en 112 bellen",
    );

    // The sentence changed, so its tick did: the two items around it are untouched.
    expect($view->items)->toHaveCount(2)
        ->and($view->items[0]->checked)->toBeFalse()
        ->and($view->items[1]->checked)->toBeFalse()
        // One row nobody reads any more, and not a growing pile of them: the same item
        // set twice keeps writing the same key.
        ->and(checklistRows())->toBe(1);
});

it('writes one row and one fact when the same tick arrives twice', function (): void {
    tickItem('112 bellen');
    tickItem('112 bellen');

    expect(checklistRows())->toBe(1)
        ->and(checklistFacts())->toBe(1);

    $checklist = app(ChecklistRepository::class)->get(uuid(1), uuid(10));

    expect($checklist->isTicked(ChecklistItemKey::fromText('112 bellen')))->toBeTrue();
});

it('stores an untick of an item the author ticked, so the learner wins', function (): void {
    $body = "- [x] Klaar van de auteur\n- [ ] Nog te doen";

    // A fresh learner with no rows sees the author's default.
    $before = app(ReadLessonChecklist::class)->for(uuid(1), uuid(10)->toString(), $body);

    expect($before->items[0]->checked)->toBeTrue()
        ->and(checklistRows())->toBe(0);

    tickItem('Klaar van de auteur', false);

    $after = app(ReadLessonChecklist::class)->for(uuid(1), uuid(10)->toString(), $body);

    expect($after->items[0]->checked)->toBeFalse()
        ->and(checklistRows())->toBe(1);
});

it('refuses a tick on a lesson behind the order rule and stores nothing', function (): void {
    expect(fn () => app(EventDispatcher::class)->dispatch(new LessonChecklistItemToggleRequested(
        uuid(90),
        at('2026-01-02 10:00:00'),
        uuid(1),
        uuid(11),
        ChecklistItemKey::fromText('112 bellen')->toString(),
        true,
    )))->toThrow(LessonOutOfOrder::class);

    // Nothing half-written: no row for the refused tick, and no fact for another context.
    expect(checklistRows())->toBe(0)
        ->and(checklistFacts())->toBe(0);
});

it('keeps a tick on its lesson when the author inserts a lesson above it', function (): void {
    seedCourseCurriculum(uuid(2), [uuid(10), uuid(11)]);
    tickItem('112 bellen');

    // The author inserts a lesson at position 1, so every lesson below it moves down one
    // place. A tick is stored on the lesson and on the item's own text, never on a
    // position: the learner comes back to lesson 10 and their tick is where they left it.
    seedCourseCurriculum(uuid(2), [uuid(9), uuid(10), uuid(11)], [], 'published', 2);

    $lessons = json_decode(
        (string) DB::connection('enrollment')->table('course_curriculum')
            ->where('course_id', uuid(2)->toString())
            ->value('lessons'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    $view = app(ReadLessonChecklist::class)->for(uuid(1), uuid(10)->toString(), checklistBody());

    expect($lessons)->toHaveCount(3)
        ->and($lessons[1]['lesson_id'])->toBe(uuid(10)->toString())
        ->and($lessons[1]['position'])->toBe(2)
        ->and($view->items[2]->checked)->toBeTrue()
        ->and(checklistRows())->toBe(1);
});
