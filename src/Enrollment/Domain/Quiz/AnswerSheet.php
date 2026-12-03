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
     * @param  list<string>  $questionIds
     */
    public function assertComplete(array $questionIds): void
    {
        $missing = array_values($this->missingAnswers($questionIds));

        if ($missing !== []) {
            throw AnswerIncomplete::forQuestions($missing);
        }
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
