<?php

declare(strict_types=1);

use Vakproef\Enrollment\Domain\Checklist\ChecklistItemKey;
use Vakproef\Enrollment\Domain\Checklist\ChecklistTasks;
use Vakproef\Enrollment\Domain\Checklist\LessonChecklist;
use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\Event\LessonChecklistItemToggled;
use Vakproef\Enrollment\Domain\Event\LessonChecklistItemToggleRequested;
use Vakproef\Enrollment\Domain\Exception\EnrollmentNotActive;
use Vakproef\Enrollment\Domain\Exception\ExamNotYetAvailable;
use Vakproef\Enrollment\Domain\Exception\LessonNotInCurriculum;
use Vakproef\Enrollment\Domain\Exception\LessonOutOfOrder;
use Vakproef\Enrollment\Domain\Quiz\Attempt;
use Vakproef\Shared\Domain\Quiz\Score;

/*
 * A tick belongs to a learner; a task list belongs to the author. The key is what keeps
 * them apart, and the aggregate is what keeps a tick out of the completion rules.
 *
 * Nothing here touches a database or the framework: the key is arithmetic over the text,
 * and "a tick is not progress" is a question the enrollment answers on its own.
 */

/** One body with three tasks, the way an author writes them. */
const CHECKLIST_BODY = <<<'MD'
## Opdrachten

- [ ] Handschoenen aantrekken
- [ ] De plek veilig stellen
- [ ] 112 bellen
MD;

/**
 * @return list<string>
 */
function checklistKeys(string $body): array
{
    return array_map(static fn ($item): string => $item->key->toString(), ChecklistTasks::parse($body));
}

it('keys an item by its text, so an item inserted above moves nothing', function (): void {
    $before = checklistKeys(CHECKLIST_BODY);
    $after = checklistKeys("- [ ] Nieuwe stap bovenaan\n".CHECKLIST_BODY);

    // The same three ticks still belong to the same three sentences.
    expect(array_slice($after, 1))->toBe($before);
});

it('gives a reworded item a new key, and leaves the others where they were', function (): void {
    $before = checklistKeys(CHECKLIST_BODY);
    $after = checklistKeys(str_replace('112 bellen', 'Eerst 112 bellen', CHECKLIST_BODY));

    expect($after[2])->not->toBe($before[2])
        ->and($after[0])->toBe($before[0])
        ->and($after[1])->toBe($before[1]);
});

it('gives two items with the same text one key, and says so by doing it', function (): void {
    $keys = checklistKeys("- [ ] Plek veilig stellen\n- [ ] 112 bellen\n- [ ] Plek veilig stellen");

    expect($keys[0])->toBe($keys[2])
        ->and($keys[0])->not->toBe($keys[1]);
});

it('ignores markdown notation and case in the key', function (): void {
    $plain = ChecklistItemKey::fromText('plek veilig stellen');
    $bold = ChecklistItemKey::fromText('**Plek   veilig** stellen');

    expect($bold->toString())->toBe($plain->toString())
        ->and($plain->toString())->toMatch('/^[0-9a-f]{8}$/');
});

it('reads the author\'s - [x] as a default, and - [ ] as none', function (): void {
    $items = ChecklistTasks::parse("- [x] Klaar voorbeeld\n- [ ] Nog doen");

    expect($items[0]->checkedByAuthor)->toBeTrue()
        ->and($items[1]->checkedByAuthor)->toBeFalse();
});

it('lifts the task items out of the body the page renders, and leaves the rest byte for byte', function (): void {
    $body = "## Opdrachten\n\n- [ ] Handschoenen aantrekken\n\nEen zin die blijft.\n\n    - [ ] Genest blijft staan";

    // Four spaces is a nested list, not a task of its own: it stays where the author put
    // it, in the body, and it is not tickable.
    expect(ChecklistTasks::withoutItems($body))
        ->toBe("## Opdrachten\n\n\nEen zin die blijft.\n\n    - [ ] Genest blijft staan");
});

it('records one fact per change and nothing at all for the same tick twice', function (): void {
    $checklist = LessonChecklist::fresh(uuid(4), uuid(10));
    $key = ChecklistItemKey::fromText('Handschoenen aantrekken');

    $checklist->set($key, true, at('2026-01-01 09:00:00'));
    $first = $checklist->pullEvents();

    $checklist->set($key, true, at('2026-01-01 09:01:00'));
    $checklist->set($key, false, at('2026-01-01 09:02:00'));

    expect($first)->toHaveCount(1)
        ->and($first[0])->toBeInstanceOf(LessonChecklistItemToggled::class)
        ->and($checklist->pullEvents())->toHaveCount(1)
        ->and($checklist->states())->toBe([$key->toString() => false]);
});

it('treats an author default and a learner answer as different things', function (): void {
    $checklist = LessonChecklist::fresh(uuid(4), uuid(10));
    $key = ChecklistItemKey::fromText('Klaar voorbeeld');

    // No row: the author's default decides, and the page has to know that nobody said
    // anything rather than read it as "unticked".
    expect($checklist->hasAnswered($key))->toBeFalse();

    $checklist->set($key, false, at('2026-01-01 09:00:00'));

    expect($checklist->hasAnswered($key))->toBeTrue()
        ->and($checklist->isTicked($key))->toBeFalse();
});

it('counts a tick as nothing: no completion, no exam, no certificate', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], [], at('2026-01-01 09:00:00'));
    $enrollment->pullEvents();

    $checklist = LessonChecklist::fresh(uuid(1), uuid(10));

    foreach (ChecklistTasks::parse(CHECKLIST_BODY) as $item) {
        $checklist->set($item->key, true, at('2026-01-01 09:10:00'));
    }

    // Every item of lesson one is ticked, and the enrollment has moved nowhere: the
    // second lesson is still the one that is open, and the exam is still closed.
    $access = $enrollment->lessonAccess();

    expect($checklist->states())->toHaveCount(3)
        ->and($enrollment->hasCompletedEveryLesson())->toBeFalse()
        ->and($access[0]->isCurrent())->toBeTrue()
        ->and($access[1]->isLocked())->toBeTrue()
        ->and($enrollment->pullEvents())->toBe([]);

    expect(fn () => $enrollment->recordAttempt(
        new Attempt(uuid(900), Attempt::EXAM, uuid(3), ['q' => 'a'], Score::fromBasisPoints(10000), true, at('2026-01-01 09:20:00')),
        at('2026-01-01 09:20:00'),
    ))->toThrow(ExamNotYetAvailable::class);
});

it('refuses a tick on a lesson behind the order rule, with the lesson that is open', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], [], at('2026-01-01 09:00:00'));

    expect(fn () => $enrollment->assertLessonIsOpen(uuid(11)))
        ->toThrow(LessonOutOfOrder::class, 'comes after');

    // The open lesson is tickable, and so is one that is finished.
    $enrollment->assertLessonIsOpen(uuid(10));
    $enrollment->completeLesson(uuid(10), at('2026-01-01 09:30:00'));

    // A finished lesson stays tickable: going back to the checklist of a lesson you did
    // is the whole point of a checklist.
    $enrollment->assertLessonIsOpen(uuid(10));
});

it('refuses a key for no text and a string that is not a key', function (): void {
    // An item with no text cannot be ticked back into existence: the key is the text.
    expect(fn () => ChecklistItemKey::fromText('   '))->toThrow(InvalidArgumentException::class);

    // A key read back from a request or a row is checked before it becomes one.
    expect(fn () => ChecklistItemKey::fromString('niet-een-sleutel'))->toThrow(InvalidArgumentException::class);
});

it('answers whether two keys are the same item', function (): void {
    expect(ChecklistItemKey::fromText('112 bellen')->equals(ChecklistItemKey::fromText('112 bellen')))->toBeTrue()
        ->and(ChecklistItemKey::fromText('112 bellen')->equals(ChecklistItemKey::fromText('112 bellen nu')))->toBeFalse();
});

it('refuses a tick on an enrollment that is no longer active, and on a lesson it does not teach', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], [], at('2026-01-01 09:00:00'));

    expect(fn () => $enrollment->assertLessonIsOpen(uuid(12)))
        ->toThrow(LessonNotInCurriculum::class);

    $enrollment->withdraw(at('2026-01-01 10:00:00'));

    expect(fn () => $enrollment->assertLessonIsOpen(uuid(10)))
        ->toThrow(EnrollmentNotActive::class);
});

it('carries the lesson, the item and the state in both events', function (): void {
    $at = at('2026-01-01 09:15:00');
    $requested = new LessonChecklistItemToggleRequested(uuid(900), $at, uuid(1), uuid(10), 'a1b2c3d4', true);
    $toggled = new LessonChecklistItemToggled(uuid(901), $at, uuid(1), uuid(10), 'a1b2c3d4', true);

    // The intent event is the whole of the request: nothing else travels from the form.
    expect($requested->occurredAt())->toEqual($at)
        ->and($requested->payload())->toBe([
            'enrollment_id' => uuid(1)->toString(),
            'lesson_id' => uuid(10)->toString(),
            'item_key' => 'a1b2c3d4',
            'checked' => true,
            'occurred_at' => '2026-01-01T09:15:00+00:00',
        ]);

    // The fact event says which learner, which lesson, which item, and in which direction.
    expect($toggled->enrollmentId()->toString())->toBe(uuid(1)->toString())
        ->and($toggled->lessonId()->toString())->toBe(uuid(10)->toString())
        ->and($toggled->itemKey())->toBe('a1b2c3d4')
        ->and($toggled->checked())->toBeTrue();
});
