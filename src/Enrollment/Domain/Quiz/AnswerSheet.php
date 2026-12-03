<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Quiz;

use Vakproef\Enrollment\Domain\Exception\AnswerIncomplete;
use Vakproef\Shared\Domain\Quiz\Score;

/**
 * The answers a trainee submitted, keyed by question id.
 *
 * The score is computed here, from the stored topic and not from anything the browser
 * says about itself: the form posts which options were picked, and every number on the
 * result page is derived from those answers and the projection's answer key.
 */
final readonly class AnswerSheet
{
    /**
     * @param  array<string, string>  $answers  question id => option id
     */
    public function __construct(private array $answers) {}

    /**
     * @param  list<string>  $questionIds
     * @return list<string>
     */
    public function missingAnswers(array $questionIds): array
    {
        $missing = [];

        foreach ($questionIds as $questionId) {
            if (! isset($this->answers[$questionId]) || $this->answers[$questionId] === '') {
                $missing[] = $questionId;
            }
        }

        return $missing;
    }

    /**
     * Refuses the first blank, by its position in the set: the list is the set's own
     * order, so position 3 is the third question on the page and on the form.
     *
     * @param  list<string>  $questionIds  in the set's own order
     */
    public function assertComplete(array $questionIds): void
    {
        $ordered = array_values($questionIds);
        $missing = $this->missingAnswers($ordered);

        if ($missing === []) {
            return;
        }

        throw AnswerIncomplete::forQuestion((int) array_search($missing[0], $ordered, true) + 1);
    }

    /**
     * @param  array<string, string>  $correctOptions  question id => option id
     */
    public function score(array $correctOptions): Score
    {
        $correct = 0;

        foreach ($correctOptions as $questionId => $optionId) {
            if (($this->answers[$questionId] ?? null) === $optionId) {
                $correct++;
            }
        }

        return Score::of($correct, count($correctOptions));
    }

    /**
     * @return array<string, string>
     */
    public function answers(): array
    {
        return $this->answers;
    }
}
