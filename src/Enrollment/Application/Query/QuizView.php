<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Application\Query;

/**
 * A lesson quiz or the final exam, ready to render, with what is known about this
 * learner's attempts: the best score, how many attempts, and when the next one opens.
 */
final readonly class QuizView
{
    /**
     * @param  list<QuizQuestionView>  $questions
     */
    public function __construct(
        public string $ownerType,
        public string $ownerId,
        public bool $isExam,
        public ?int $passMark,
        public array $questions,
        public ?int $bestScoreBasisPoints,
        public int $attempts,
        public ?string $retryAt,
        public bool $passed,
    ) {}

    public function isEmpty(): bool
    {
        return $this->questions === [];
    }

    public function canAttempt(): bool
    {
        return ! $this->passed && $this->retryAt === null;
    }

    public function passMarkLabel(): string
    {
        return $this->passMark === null ? '' : $this->passMark.'%';
    }
}
