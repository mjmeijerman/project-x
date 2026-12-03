<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

/**
 * What a trainee reads about one question right after answering a lesson quiz: what they
 * picked, what was right, and one sentence on why the wrong option is wrong.
 */
final readonly class QuizFeedback
{
    public function __construct(
        public string $questionId,
        public string $prompt,
        public string $chosenLabel,
        public string $correctLabel,
        public string $explanation,
        public bool $correct,
    ) {}
}
