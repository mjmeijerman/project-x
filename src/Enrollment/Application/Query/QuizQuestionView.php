<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

/**
 * A question as the page renders it: a prompt and its options.
 *
 * What is missing here is the point: the correct option is not in this object, so it
 * cannot reach the browser before a submit.
 */
final readonly class QuizQuestionView
{
    /**
     * @param  list<QuizOptionView>  $options
     */
    public function __construct(
        public string $id,
        public int $position,
        public string $prompt,
        public array $options,
    ) {}
}
