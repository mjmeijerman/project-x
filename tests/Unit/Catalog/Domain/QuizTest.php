<?php

declare(strict_types=1);

use Vakproef\Catalog\Domain\Content\TranslatedText;
use Vakproef\Catalog\Domain\Event\QuestionSetPayload;
use Vakproef\Catalog\Domain\Exception\EmptyTranslation;
use Vakproef\Catalog\Domain\Exception\InvalidPassMark;
use Vakproef\Catalog\Domain\Exception\InvalidQuestion;
use Vakproef\Catalog\Domain\Quiz\Option;
use Vakproef\Catalog\Domain\Quiz\PassMark;
use Vakproef\Catalog\Domain\Quiz\Question;
use Vakproef\Catalog\Domain\Quiz\QuestionSet;
use Vakproef\Catalog\Domain\Quiz\SetOwner;
use Vakproef\Shared\Domain\Quiz\Score;

/*
 * The question rules, in pure PHP: what makes a question legal, and what a pass mark means.
 */

function prompt(string $nl = 'Wat doet een route?', string $en = 'What does a route do?'): TranslatedText
{
    return TranslatedText::of(['nl' => $nl, 'en' => $en]);
}

function option(int $position, bool $correct, string $nl = 'antwoord', string $en = 'answer'): Option
{
    return new Option(uuid(500 + $position), $position, TranslatedText::of(['nl' => $nl.' '.$position, 'en' => $en.' '.$position]), $correct);
}

it('refuses a translation that is only whitespace', function (): void {
    expect(fn (): TranslatedText => TranslatedText::of(['nl' => '  ', 'en' => 'text']))
        ->toThrow(EmptyTranslation::class);
});

it('falls back to Dutch when a locale is missing, and says which ones are missing', function (): void {
    $text = TranslatedText::of(['nl' => 'Nederlands']);

    expect($text->inOrFallback('en'))->toBe('Nederlands')
        ->and($text->missing())->toBe(['en'])
        ->and($text->with('en', 'English')->missing())->toBe([])
        ->and($text->with('en', 'English')->in('en'))->toBe('English');
});

it('refuses a question whose options do not have exactly one correct answer', function (): void {
    $build = fn (): Question => new Question(
        uuid(1),
        1,
        prompt(),
        prompt('Omdat de router het pad leest.', 'Because the router reads the path.'),
        [option(1, false), option(2, false), option(3, false)],
    );

    expect($build)->toThrow(InvalidQuestion::class);
});

it('refuses a question with one option, or with six', function (): void {
    $build = fn (int $count): Question => new Question(
        uuid(1),
        1,
        prompt(),
        prompt('Uitleg.', 'Explanation.'),
        array_map(static fn (int $i): Option => option($i, $i === 1), range(1, $count)),
    );

    expect(fn (): Question => $build(1))->toThrow(InvalidQuestion::class)
        ->and(fn (): Question => $build(6))->toThrow(InvalidQuestion::class)
        ->and($build(2)->correctOptionId()->toString())->toBe(uuid(501)->toString());
});

it('refuses a question that is not complete in both locales', function (): void {
    $options = [option(1, true), option(2, false)];

    // A question is not published half-translated: the aggregate says so, not the form.
    expect(fn (): Question => new Question(uuid(1), 1, TranslatedText::of(['nl' => 'Alleen Nederlands']), prompt('Uitleg.', 'Explanation.'), $options))
        ->toThrow(InvalidQuestion::class);

    expect(fn (): Question => new Question(uuid(1), 1, prompt(), TranslatedText::of(['nl' => 'Alleen Nederlands']), $options))
        ->toThrow(InvalidQuestion::class);
});

it('scores in basis points, so the pass mark is exact', function (): void {
    $passMark = PassMark::ofPercent(70);

    expect(Score::of(7, 10)->basisPoints())->toBe(7000)
        ->and($passMark->accepts(Score::of(7, 10)))->toBeTrue()
        ->and($passMark->accepts(Score::of(69, 100)))->toBeFalse()
        ->and($passMark->accepts(Score::of(6999, 10000)))->toBeFalse()
        ->and(Score::of(2, 3)->percent())->toBe(66.66);
});

it('refuses a pass mark outside one to a hundred percent', function (): void {
    expect(fn (): PassMark => PassMark::ofPercent(0))->toThrow(InvalidPassMark::class)
        ->and(fn (): PassMark => PassMark::ofPercent(101))->toThrow(InvalidPassMark::class);
});

it('renumbers a set when a question is reordered or removed', function (): void {
    $set = QuestionSet::open(uuid(1), uuid(2), SetOwner::lesson(uuid(10)));

    foreach ([1, 2, 3] as $number) {
        $set->author(uuid(100 + $number), prompt(), prompt('Uitleg.', 'Explanation.'), [option(1, true), option(2, false)], at('2026-01-01 09:00:00'));
    }

    $set->reorder([uuid(103), uuid(101), uuid(102)], at('2026-01-01 10:00:00'));

    expect(array_map(static fn ($q): int => $q->position(), $set->questions()))->toBe([1, 2, 3])
        ->and(array_map(static fn ($q): string => $q->id()->toString(), $set->questions()))
        ->toBe([uuid(103)->toString(), uuid(101)->toString(), uuid(102)->toString()]);

    $set->remove(uuid(101), at('2026-01-01 11:00:00'));

    expect($set->questions())->toHaveCount(2)
        ->and(array_map(static fn ($q): int => $q->position(), $set->questions()))->toBe([1, 2]);
});

it('only allows a pass mark on the exam, and never on a lesson quiz', function (): void {
    $quiz = QuestionSet::open(uuid(1), uuid(2), SetOwner::lesson(uuid(10)));
    $exam = QuestionSet::open(uuid(1), uuid(2), SetOwner::exam(uuid(2)));

    expect(fn () => $quiz->setPassMark(PassMark::ofPercent(70), at('2026-01-01 09:00:00')))
        ->toThrow(InvalidQuestion::class);

    $exam->setPassMark(PassMark::ofPercent(70), at('2026-01-01 09:00:00'));

    expect($exam->passMark()?->percent())->toBe(70);
});

it('records one fact event per write, carrying the whole set', function (): void {
    $set = QuestionSet::open(uuid(1), uuid(2), SetOwner::lesson(uuid(10)));

    $set->author(uuid(101), prompt(), prompt('Uitleg.', 'Explanation.'), [option(1, true), option(2, false)], at('2026-01-01 09:00:00'));

    $events = $set->pullEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0]->eventName())->toBe('catalog.question_set_changed')
        ->and($events[0]->payload()['questions'])->toHaveCount(1)
        ->and($set->pullEvents())->toBe([]);
});

it('asks a stored question what its right answer is', function (): void {
    $question = new Question(uuid(100), 1, prompt(), prompt('Uitleg.', 'Explanation.'), [option(1, true), option(2, false)]);

    expect($question->position())->toBe(1)
        ->and($question->prompt()->in('nl'))->toBe('Wat doet een route?')
        ->and($question->explanation()->in('en'))->toBe('Explanation.')
        ->and($question->correctOptionId()->equals(uuid(501)))->toBeTrue()
        ->and($question->isCorrectOption(uuid(501)))->toBeTrue()
        ->and($question->isCorrectOption(uuid(502)))->toBeFalse()
        ->and($question->options())->toHaveCount(2);
});

it('refuses a question that has no right answer at all', function (): void {
    expect(fn () => new Question(uuid(100), 1, prompt(), prompt('Uitleg.', 'Explanation.'), [option(1, false), option(2, false)]))
        ->toThrow(InvalidQuestion::class);

    expect(fn () => new Question(uuid(100), 1, prompt(), prompt('Uitleg.', 'Explanation.'), []))
        ->toThrow(InvalidQuestion::class);
});

it('refuses a position below one, on a question and on its options', function (): void {
    expect(fn () => new Question(uuid(100), 0, prompt(), prompt('Uitleg.', 'Explanation.'), [option(1, true)]))
        ->toThrow(InvalidQuestion::class);

    expect(fn () => new Option(uuid(500), 0, prompt(), true))
        ->toThrow(InvalidQuestion::class);
});

it('starts a translation empty, and falls back to the shipped default when nothing is there', function (): void {
    $empty = TranslatedText::empty();

    expect($empty->isComplete())->toBeFalse()
        ->and($empty->missing())->toBe(['nl', 'en'])
        ->and($empty->inOrFallback('en'))->toBeNull()
        ->and($empty->with('nl', 'Eerste hulp')->in('nl'))->toBe('Eerste hulp')
        ->and($empty->with('nl', 'Eerste hulp')->inOrFallback('en'))->toBe('Eerste hulp');
});

it('refuses an option label that is missing a shipped locale', function (): void {
    $label = TranslatedText::of(['nl' => 'antwoord']);

    expect(fn () => new Question(uuid(100), 1, prompt(), prompt('Uitleg.', 'Explanation.'), [new Option(uuid(500), 1, $label, true), option(2, false)]))
        ->toThrow(InvalidQuestion::class);
});

it('keeps the position of a question that is authored again', function (): void {
    $set = QuestionSet::open(uuid(1), uuid(2), SetOwner::lesson(uuid(10)));

    $set->author(uuid(101), prompt(), prompt('Uitleg.', 'Explanation.'), [option(1, true), option(2, false)], at('2026-01-01 09:00:00'));
    $set->author(uuid(102), prompt(), prompt('Uitleg.', 'Explanation.'), [option(1, true), option(2, false)], at('2026-01-01 09:00:00'));
    $set->author(uuid(101), prompt('Nieuwe vraag?', 'New question?'), prompt('Uitleg.', 'Explanation.'), [option(1, true), option(2, false)], at('2026-01-01 10:00:00'));

    expect($set->questions())->toHaveCount(2)
        ->and($set->questions()[0]->position())->toBe(1)
        ->and($set->questions()[0]->prompt()->in('en'))->toBe('New question?');
});

it('refuses a reorder or a removal that does not name the set', function (): void {
    $set = QuestionSet::open(uuid(1), uuid(2), SetOwner::lesson(uuid(10)));

    $set->author(uuid(101), prompt(), prompt('Uitleg.', 'Explanation.'), [option(1, true), option(2, false)], at('2026-01-01 09:00:00'));
    $set->author(uuid(102), prompt(), prompt('Uitleg.', 'Explanation.'), [option(1, true), option(2, false)], at('2026-01-01 09:00:00'));

    // A reorder that forgets one question, and one that names a stranger, both leave the
    // set as it was: a half-applied order is a set nobody can answer consistently.
    expect(fn () => $set->reorder([uuid(101)], at('2026-01-01 10:00:00')))->toThrow(InvalidQuestion::class);
    expect(fn () => $set->reorder([uuid(101), uuid(999)], at('2026-01-01 10:00:00')))->toThrow(InvalidQuestion::class);
    expect(fn () => $set->remove(uuid(999), at('2026-01-01 11:00:00')))->toThrow(InvalidQuestion::class);
});

it('knows an empty set, and says which lesson or course it belongs to', function (): void {
    $set = QuestionSet::open(uuid(1), uuid(2), SetOwner::lesson(uuid(10)));

    expect($set->isEmpty())->toBeTrue()
        ->and(SetOwner::lesson(uuid(10))->isExam())->toBeFalse()
        ->and(SetOwner::exam(uuid(2))->isExam())->toBeTrue()
        ->and(SetOwner::lesson(uuid(10))->is(SetOwner::lesson(uuid(10))))->toBeTrue()
        ->and(SetOwner::lesson(uuid(10))->is(SetOwner::exam(uuid(10))))->toBeFalse()
        ->and(SetOwner::lesson(uuid(10))->type())->toBe('lesson')
        ->and(SetOwner::lesson(uuid(10))->id()->equals(uuid(10)))->toBeTrue();

    expect(fn () => SetOwner::of('module', uuid(10)))->toThrow(InvalidQuestion::class);
});

it('moves a question or an option to another position without touching the rest', function (): void {
    $moved = option(1, true)->movedTo(3);
    $question = new Question(uuid(100), 1, prompt(), prompt('Uitleg.', 'Explanation.'), [option(1, true), option(2, false)]);
    $movedQuestion = $question->movedTo(2);

    expect($moved->position())->toBe(3)
        ->and($moved->isCorrect())->toBeTrue()
        ->and($moved->label()->in('nl'))->toBe('antwoord 1')
        ->and($movedQuestion->position())->toBe(2)
        ->and($movedQuestion->id()->equals(uuid(100)))->toBeTrue()
        ->and($question->position())->toBe(1);
});

it('writes the whole set as a snapshot, in one shape for the projector', function (): void {
    $set = QuestionSet::open(uuid(1), uuid(2), SetOwner::exam(uuid(2)));
    $set->author(uuid(101), prompt(), prompt('Uitleg.', 'Explanation.'), [option(1, true), option(2, false)], at('2026-01-01 09:00:00'));
    $set->setPassMark(PassMark::ofPercent(70), at('2026-01-01 09:00:00'));

    $snapshot = QuestionSetPayload::of($set);

    expect($snapshot['set_id'])->toBe(uuid(1)->toString())
        ->and($snapshot['owner_type'])->toBe('course')
        ->and($snapshot['pass_mark'])->toBe(70)
        ->and($snapshot['questions'][0]['position'])->toBe(1)
        ->and($snapshot['questions'][0]['options'])->toHaveCount(2);
});

it('refuses a score that cannot exist', function (): void {
    expect(fn () => Score::of(1, 0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Score::of(3, 2))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Score::of(-1, 2))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Score::fromBasisPoints(-1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Score::fromBasisPoints(Score::FULL + 1))->toThrow(InvalidArgumentException::class)
        ->and(Score::fromBasisPoints(7_000)->basisPoints())->toBe(7_000)
        ->and(Score::of(1, 3)->basisPoints())->toBe(3_333);
});
