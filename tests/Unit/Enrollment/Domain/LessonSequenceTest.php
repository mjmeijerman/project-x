<?php

declare(strict_types=1);

use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\LessonAccess;
use Vakproef\Enrollment\Domain\LessonSequence;

/*
 * One rule, two readers: the aggregate that refuses a write and the page that renders it.
 *
 * These tests pin the rule itself, in pure PHP, so both readers are answered by the same
 * thing. A page that greys a button the server would accept, or the other way round, is a
 * second implementation of this file - which is what these prevent.
 */

/**
 * @param  list<LessonAccess>  $access
 * @return list<string>
 */
function accessOf(array $access): array
{
    return array_map(
        static fn (LessonAccess $lesson): string => $lesson->lessonId.' '.(match (true) {
            $lesson->completed => 'done',
            $lesson->open => 'open',
            default => 'waiting on '.$lesson->waitingFor,
        }),
        $access,
    );
}

it('opens every lesson up to the first one that is not done, and closes the rest', function (): void {
    expect(accessOf(LessonSequence::access(['a', 'b', 'c'], [])))
        ->toBe(['a open', 'b waiting on 1', 'c waiting on 1']);
});

it('marks a done lesson done, and opens the one after it', function (): void {
    expect(accessOf(LessonSequence::access(['a', 'b', 'c'], ['a'])))
        ->toBe(['a done', 'b open', 'c waiting on 2']);
});

it('closes nothing once the whole course is done', function (): void {
    expect(accessOf(LessonSequence::access(['a', 'b'], ['a', 'b'])))
        ->toBe(['a done', 'b done']);
});

it('has nothing to say about an empty curriculum', function (): void {
    expect(LessonSequence::access([], []))->toBe([]);
});

it('names a waiting lesson after the one holding it up, with its place and its id', function (): void {
    $access = LessonSequence::access(['a', 'b', 'c'], ['a'], ['b' => 'Reanimatie']);

    expect($access[2]->waitingFor)->toBe('Reanimatie')
        ->and($access[2]->waitingForPosition)->toBe(2)
        ->and($access[2]->waitingForLessonId)->toBe('b');
});

it('numbers a lesson it cannot name, so a sentence never says "les "', function (): void {
    $access = LessonSequence::access(['a', 'b'], []);

    expect($access[1]->waitingFor)->toBe('1')
        ->and($access[1]->waitingForPosition)->toBe(1);
});

it('answers for one lesson, by id, and says nothing about one the course does not hold', function (): void {
    expect(LessonSequence::forLesson(['a', 'b'], [], 'b')?->isLocked())->toBeTrue()
        ->and(LessonSequence::forLesson(['a', 'b'], ['a'], 'b')?->open)->toBeTrue()
        ->and(LessonSequence::forLesson(['a', 'b'], ['a'], 'b')?->isCurrent())->toBeTrue()
        ->and(LessonSequence::forLesson(['a', 'b'], [], 'a')?->isCurrent())->toBeTrue()
        ->and(LessonSequence::forLesson(['a', 'b'], ['a'], 'a')?->isCurrent())->toBeFalse()
        ->and(LessonSequence::forLesson(['a', 'b'], [], 'zzz'))->toBeNull();
});

it('gives the aggregate the same answer the page renders', function (): void {
    $enrollment = Enrollment::enroll(
        uuid(1),
        uuid(2),
        learnerName(),
        uuid(3),
        [uuid(10), uuid(11)],
        [],
        at('2026-01-01 09:00:00'),
        [uuid(10)->toString() => 'De hulpverleningsketen', uuid(11)->toString() => 'Reanimatie'],
    );

    $before = array_map(
        static fn (LessonAccess $lesson): array => [$lesson->lessonId, $lesson->completed, $lesson->open, $lesson->waitingFor],
        $enrollment->lessonAccess(),
    );

    expect($before)->toBe([
        [uuid(10)->toString(), false, true, null],
        [uuid(11)->toString(), false, false, 'De hulpverleningsketen'],
    ]);

    $enrollment->completeLesson(uuid(10), at('2026-01-02 10:00:00'));

    $after = $enrollment->lessonAccess();

    expect($after[0]->completed)->toBeTrue()
        ->and($after[0]->open)->toBeTrue()
        ->and($after[1]->open)->toBeTrue()
        ->and($after[1]->waitingFor)->toBeNull();
});
