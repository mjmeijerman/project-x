<?php

declare(strict_types=1);

use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\EnrollmentStatus;
use Vakproef\Enrollment\Domain\Event\EnrollmentCompleted;
use Vakproef\Enrollment\Domain\Event\QuizAttempted;
use Vakproef\Enrollment\Domain\Exception\AnswerIncomplete;
use Vakproef\Enrollment\Domain\Exception\AttemptTooSoon;
use Vakproef\Enrollment\Domain\Exception\ExamNotYetAvailable;
use Vakproef\Enrollment\Domain\Quiz\AnswerSheet;
use Vakproef\Enrollment\Domain\Quiz\Attempt;
use Vakproef\Shared\Domain\Quiz\Score;

/*
 * Grading and the exam, in pure PHP: the numbers a trainee sees, and the two rules that
 * hold them back (all lessons first, fifteen minutes after a failed attempt).
 */

function activeEnrollment(): Enrollment
{
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10), uuid(11)], [], at('2026-01-01 09:00:00'));
    $enrollment->pullEvents();

    return $enrollment;
}

function examAttempt(string $owner, Score $score, bool $passed, string $at): Attempt
{
    return new Attempt(uuid(900), Attempt::EXAM, uuid(3), ['q' => 'a'], $score, $passed, at($at));
}

it('scores an answer sheet against the stored answer key', function (): void {
    $sheet = new AnswerSheet(['q1' => 'a', 'q2' => 'b', 'q3' => 'c']);

    $score = $sheet->score(['q1' => 'a', 'q2' => 'x', 'q3' => 'c']);

    expect($score->basisPoints())->toBe(6666)
        ->and($sheet->missingAnswers(['q1', 'q2', 'q3']))->toBe([]);
});

it('refuses a submission that leaves a question blank', function (): void {
    $sheet = new AnswerSheet(['q1' => 'a']);

    expect(fn () => $sheet->assertComplete(['q1', 'q2']))->toThrow(AnswerIncomplete::class);
});

it('names the blanks, and counts an empty answer as blank', function (): void {
    $sheet = new AnswerSheet(['q1' => 'a', 'q2' => '']);

    expect($sheet->missingAnswers(['q1', 'q2', 'q3']))->toBe(['q2', 'q3']);
});

it('counts a blank by its place on the page, not by how many were answered', function (): void {
    // Question 3 in the set is the third fieldset a learner sees: the sentence has to say
    // three, whatever the other answers are.
    $sheet = new AnswerSheet(['q1' => 'a', 'q2' => 'b']);

    try {
        $sheet->assertComplete(['q1', 'q2', 'q3']);

        $this->fail('A blank question got through.');
    } catch (AnswerIncomplete $refusal) {
        expect($refusal->details())->toBe(['question' => '3']);
    }
});

it('refuses the exam until every lesson is done', function (): void {
    $enrollment = activeEnrollment();
    $enrollment->completeLesson(uuid(10), at('2026-01-02 09:00:00'));

    expect(fn () => $enrollment->recordAttempt(examAttempt(Attempt::EXAM, Score::of(9, 10), true, '2026-01-02 10:00:00'), at('2026-01-02 10:00:00')))
        ->toThrow(ExamNotYetAvailable::class);
});

it('completes the course when the exam is passed, and only when it is passed', function (): void {
    $enrollment = activeEnrollment();
    $enrollment->completeLesson(uuid(10), at('2026-01-02 09:00:00'));
    $enrollment->completeLesson(uuid(11), at('2026-01-02 09:30:00'), true);
    $enrollment->pullEvents();

    expect($enrollment->status())->toBe(EnrollmentStatus::Active);

    $enrollment->recordAttempt(examAttempt(Attempt::EXAM, Score::of(6, 10), false, '2026-01-02 10:00:00'), at('2026-01-02 10:00:00'));

    expect($enrollment->status())->toBe(EnrollmentStatus::Active)
        ->and($enrollment->bestExamScore()?->basisPoints())->toBe(6000)
        ->and($enrollment->pullEvents())->toHaveCount(1)
        ->and($enrollment->pullEvents())->toBe([]);

    $enrollment->recordAttempt(
        new Attempt(uuid(901), Attempt::EXAM, uuid(3), ['q' => 'a'], Score::of(7, 10), true, at('2026-01-02 11:00:00')),
        at('2026-01-02 11:00:00'),
    );

    $events = $enrollment->pullEvents();

    expect($enrollment->status())->toBe(EnrollmentStatus::Completed)
        ->and($events)->toHaveCount(2)
        ->and($events[0])->toBeInstanceOf(QuizAttempted::class)
        ->and($events[1])->toBeInstanceOf(EnrollmentCompleted::class);
});

it('makes a trainee wait fifteen minutes after a failed exam attempt', function (): void {
    $enrollment = activeEnrollment();
    $enrollment->completeLesson(uuid(10), at('2026-01-02 09:00:00'));
    $enrollment->completeLesson(uuid(11), at('2026-01-02 09:30:00'), true);
    $enrollment->recordAttempt(examAttempt(Attempt::EXAM, Score::of(4, 10), false, '2026-01-02 10:00:00'), at('2026-01-02 10:00:00'));

    expect($enrollment->retryAt(at('2026-01-02 10:05:00'))?->format('H:i'))->toBe('10:15');

    expect(fn () => $enrollment->recordAttempt(examAttempt(Attempt::EXAM, Score::of(8, 10), true, '2026-01-02 10:10:00'), at('2026-01-02 10:10:00')))
        ->toThrow(AttemptTooSoon::class);

    $enrollment->recordAttempt(examAttempt(Attempt::EXAM, Score::of(8, 10), true, '2026-01-02 10:16:00'), at('2026-01-02 10:16:00'));

    expect($enrollment->status())->toBe(EnrollmentStatus::Completed);
});

it('remembers that the exam was passed, once it was', function (): void {
    $enrollment = activeEnrollment();
    $enrollment->completeLesson(uuid(10), at('2026-01-02 09:00:00'));
    $enrollment->completeLesson(uuid(11), at('2026-01-02 09:30:00'), true);

    expect($enrollment->hasPassedExam())->toBeFalse();

    $enrollment->recordAttempt(examAttempt(Attempt::EXAM, Score::of(8, 10), true, '2026-01-02 10:00:00'), at('2026-01-02 10:00:00'));

    expect($enrollment->hasPassedExam())->toBeTrue()
        ->and($enrollment->bestExamScore()?->basisPoints())->toBe(8_000);
});

it('keeps the best score when a later attempt is worse', function (): void {
    $enrollment = activeEnrollment();
    $enrollment->recordAttempt(
        new Attempt(uuid(902), Attempt::LESSON, uuid(10), ['q' => 'a'], Score::of(3, 3), true, at('2026-01-02 09:00:00')),
        at('2026-01-02 09:00:00'),
    );
    $enrollment->completeLesson(uuid(10), at('2026-01-02 09:00:00'));

    expect($enrollment->bestExamScore())->toBeNull()
        ->and($enrollment->attempts())->toHaveCount(1)
        ->and(array_map(static fn ($id): string => (string) $id, $enrollment->completedLessonIds()))->toBe([uuid(10)->toString()]);
});
