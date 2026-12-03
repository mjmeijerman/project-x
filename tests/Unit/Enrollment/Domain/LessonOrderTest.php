<?php

declare(strict_types=1);

use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\Exception\AnswerIncomplete;
use Vakproef\Enrollment\Domain\Exception\LessonOutOfOrder;
use Vakproef\Enrollment\Domain\Quiz\AnswerSheet;
use Vakproef\Enrollment\Domain\Quiz\Attempt;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Exception\RefusalDetails;
use Vakproef\Shared\Domain\Quiz\Score;

/*
 * The order a course is walked in, in pure PHP.
 *
 * The rule lives in the aggregate, not in a view: the page can hide a button, and a
 * request that arrives anyway still has to be refused. These tests never touch a
 * controller, so what passes here is what the domain promises whoever calls it.
 */

/**
 * Two lessons where the curriculum knows both titles, so a refusal can name one.
 */
function orderedEnrollment(): Enrollment
{
    return Enrollment::enroll(
        uuid(1),
        uuid(2),
        learnerName(),
        uuid(3),
        [uuid(10), uuid(11)],
        [],
        at('2026-01-01 09:00:00'),
        [uuid(10)->toString() => 'De hulpverleningsketen', uuid(11)->toString() => 'Reanimatie bij een volwassene'],
    );
}

function lessonAttempt(): Attempt
{
    return new Attempt(uuid(900), Attempt::LESSON, uuid(11), ['q' => 'a'], Score::of(1, 1), false, at('2026-01-02 10:00:00'));
}

it('refuses a lesson whose predecessor is still open, and names that lesson', function (): void {
    $enrollment = orderedEnrollment();

    expect(fn () => $enrollment->completeLesson(uuid(11), at('2026-01-02 10:00:00')))
        ->toThrow(LessonOutOfOrder::class);
});

it('says which lesson to finish first, in a sentence a learner can act on', function (): void {
    $enrollment = orderedEnrollment();

    try {
        $enrollment->completeLesson(uuid(11), at('2026-01-02 10:00:00'));

        $this->fail('A lesson after an open one was completed.');
    } catch (LessonOutOfOrder $refusal) {
        // The domain's own vocabulary, not just the aggregate's: a refusal is what the
        // HTTP layer turns into 409, and details are what fill in the sentence.
        expect(class_implements($refusal))->toHaveKeys([DomainRuleViolation::class, RefusalDetails::class])
            ->and($refusal->errorCode())->toBe('lesson_out_of_order')
            ->and($refusal->details())->toBe(['lesson' => 'De hulpverleningsketen']);
    }
});

it('falls back to the position when the curriculum carries no title', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], [], at('2026-01-01 09:00:00'));

    try {
        $enrollment->completeLesson(uuid(11), at('2026-01-02 10:00:00'));

        $this->fail('A lesson after an open one was completed.');
    } catch (LessonOutOfOrder $refusal) {
        // "Finish lesson 1 first": a number is not a title, but it is still something to
        // look for, and a sentence with an empty slot is not.
        expect($refusal->details())->toBe(['lesson' => '1']);
    }
});

it('opens the first lesson without asking anything', function (): void {
    $enrollment = orderedEnrollment();

    $enrollment->completeLesson(uuid(10), at('2026-01-02 09:00:00'));

    expect($enrollment->hasCompletedEveryLesson())->toBeFalse()
        ->and($enrollment->progress())->toHaveCount(1);
});

it('opens the second lesson once the first one is done', function (): void {
    $enrollment = orderedEnrollment();

    $enrollment->completeLesson(uuid(10), at('2026-01-02 09:00:00'));
    $enrollment->completeLesson(uuid(11), at('2026-01-02 10:00:00'));

    expect($enrollment->hasCompletedEveryLesson())->toBeTrue();
});

it('refuses a lesson quiz that arrives before its lesson is open', function (): void {
    $enrollment = orderedEnrollment();

    expect(fn () => $enrollment->recordAttempt(lessonAttempt(), at('2026-01-02 10:00:00')))
        ->toThrow(LessonOutOfOrder::class);
});

it('records nothing when the lesson quiz is refused', function (): void {
    $enrollment = orderedEnrollment();

    try {
        $enrollment->recordAttempt(lessonAttempt(), at('2026-01-02 10:00:00'));
    } catch (LessonOutOfOrder) {
        // Expected: the refusal is the point of the test.
    }

    // A quiz is not a way around the lesson, and a refused attempt leaves no trace.
    expect($enrollment->bestExamScore())->toBeNull()
        ->and($enrollment->progress())->toBe([]);
});

it('takes a lesson quiz once the lesson before it is done', function (): void {
    $enrollment = orderedEnrollment();

    $enrollment->completeLesson(uuid(10), at('2026-01-02 09:00:00'));
    $enrollment->recordAttempt(lessonAttempt(), at('2026-01-02 10:00:00'));
    // The handler closes the lesson after the attempt is recorded; the aggregate keeps
    // those two steps apart on purpose.
    $enrollment->completeLesson(uuid(11), at('2026-01-02 10:00:00'), true);

    expect($enrollment->hasCompletedEveryLesson())->toBeTrue();
});

it('names the question that was left blank, by its position in the set', function (): void {
    $sheet = new AnswerSheet(['q1' => 'a']);

    try {
        $sheet->assertComplete(['q1', 'q2', 'q3']);

        $this->fail('An incomplete answer sheet was accepted.');
    } catch (AnswerIncomplete $refusal) {
        expect($refusal->errorCode())->toBe('answer_incomplete')
            ->and($refusal->details())->toBe(['question' => '2']);
    }
});
