<?php

declare(strict_types=1);

use Vakproef\Enrollment\Domain\Enrollment;
use Vakproef\Enrollment\Domain\Exception\EnrollmentNotActive;
use Vakproef\Enrollment\Domain\Exception\QuizNotFound;
use Vakproef\Enrollment\Domain\Quiz\AnswerSheet;
use Vakproef\Enrollment\Domain\Quiz\Attempt;
use Vakproef\Enrollment\Domain\Quiz\ProjectedOption;
use Vakproef\Enrollment\Domain\Quiz\ProjectedQuestion;
use Vakproef\Enrollment\Domain\Quiz\ProjectedQuestionSet;
use Vakproef\Shared\Domain\Quiz\Score;

/*
 * What this context knows about a question after the catalog told it: the answer key stays
 * on the server, and a page is built by asking these objects for one locale at a time.
 */

function projectedSet(): ProjectedQuestionSet
{
    return new ProjectedQuestionSet(
        Attempt::LESSON,
        uuid(10),
        uuid(3),
        70,
        [
            new ProjectedQuestion(
                uuid(5),
                1,
                ['nl' => 'Wat doet een route?', 'en' => 'What does a route do?'],
                ['nl' => 'Hij koppelt een url aan code.', 'en' => 'It maps a url to code.'],
                [
                    new ProjectedOption(uuid(20)->toString(), 1, ['nl' => 'Koppelen', 'en' => 'Mapping']),
                    new ProjectedOption(uuid(21)->toString(), 2, ['nl' => 'Niets', 'en' => 'Nothing']),
                ],
                uuid(20)->toString(),
            ),
            new ProjectedQuestion(
                uuid(6),
                2,
                ['nl' => 'Wat is een controller?'],
                ['nl' => 'De plek waar een verzoek binnenkomt.'],
                [new ProjectedOption(uuid(22)->toString(), 1, ['nl' => 'Een klasse'])],
                uuid(22)->toString(),
            ),
        ],
    );
}

it('reads one locale of a projected question, and falls back to Dutch', function (): void {
    $set = projectedSet();
    $question = $set->questions()[0];

    expect($set->ownerType())->toBe('lesson')
        ->and($set->ownerId()->equals(uuid(10)))->toBeTrue()
        ->and($set->courseId()->equals(uuid(3)))->toBeTrue()
        ->and($set->isExam())->toBeFalse()
        ->and($question->id()->equals(uuid(5)))->toBeTrue()
        ->and($question->position())->toBe(1)
        ->and($question->prompt())->toBe(['nl' => 'Wat doet een route?', 'en' => 'What does a route do?'])
        ->and($question->explanation()['en'])->toBe('It maps a url to code.')
        ->and($question->promptIn('en'))->toBe('What does a route do?')
        ->and($set->questions()[1]->promptIn('en'))->toBe('Wat is een controller?')
        ->and($set->questions()[1]->explanationIn('en'))->toBe('De plek waar een verzoek binnenkomt.')
        // The answer key is on the server object only; the page never renders it.
        ->and($question->correctOptionId())->toBe(uuid(20)->toString())
        ->and($question->accepts(uuid(20)->toString()))->toBeTrue()
        ->and($question->accepts(uuid(21)->toString()))->toBeFalse()
        ->and($question->optionLabel(uuid(21)->toString(), 'nl'))->toBe('Niets')
        ->and($question->optionLabel(uuid(999)->toString(), 'nl'))->toBe('');
});

it('keeps the label and the position of a projected option', function (): void {
    $option = new ProjectedOption('a', 2, ['nl' => 'Twee', 'en' => 'Two']);

    expect($option->id())->toBe('a')
        ->and($option->position())->toBe(2)
        ->and($option->label())->toBe(['nl' => 'Twee', 'en' => 'Two'])
        ->and($option->labelIn('en'))->toBe('Two')
        ->and((new ProjectedOption('b', 1, []))->labelIn('en'))->toBe('');
});

it('scores a complete sheet and hands back the answers it was given', function (): void {
    $sheet = new AnswerSheet([uuid(5)->toString() => uuid(20)->toString()]);

    expect($sheet->answers())->toBe([uuid(5)->toString() => uuid(20)->toString()])
        ->and($sheet->score([uuid(5)->toString() => uuid(20)->toString()])->basisPoints())->toBe(Score::FULL)
        ->and($sheet->missingAnswers([uuid(5)->toString()]))->toBe([]);
});

it('says which attempt belongs to which quiz', function (): void {
    $attempt = new Attempt(uuid(900), Attempt::EXAM, uuid(3), [], Score::of(7, 10), false, at('2026-01-01 09:00:00'));

    expect($attempt->isExam())->toBeTrue()
        ->and($attempt->isFor(Attempt::EXAM, uuid(3)))->toBeTrue()
        ->and($attempt->isFor(Attempt::LESSON, uuid(3)))->toBeFalse()
        ->and($attempt->recordedAt())->toEqual(at('2026-01-01 09:00:00'));
});

it('refuses an attempt on an enrollment that is not active', function (): void {
    $enrollment = Enrollment::enroll(uuid(1), uuid(2), learnerName(), uuid(3), [uuid(10)], [], at('2026-01-01 09:00:00'));
    $enrollment->pullEvents();
    $enrollment->cancel();

    expect(fn () => $enrollment->recordAttempt(
        new Attempt(uuid(901), Attempt::LESSON, uuid(10), [], Score::of(1, 1), true, at('2026-01-02 10:00:00')),
        at('2026-01-02 10:00:00'),
    ))->toThrow(EnrollmentNotActive::class);
});

it('says which quiz it could not find', function (): void {
    $missing = QuizNotFound::for('lesson', uuid(10));

    expect($missing->errorCode())->toBe('quiz_not_found')
        ->and($missing->getMessage())->toContain(uuid(10)->toString())
        ->and((new Attempt(uuid(900), Attempt::EXAM, uuid(3), [], Score::of(1, 1), false, at('2026-01-01 09:00:00')))->isFor(Attempt::EXAM, uuid(4)))->toBeFalse();
});
