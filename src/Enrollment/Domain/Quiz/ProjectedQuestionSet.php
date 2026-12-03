<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Quiz;

use Vakproef\Shared\Domain\Id;

/**
 * A question set as this context knows it: copied from the catalog's fact event, with the
 * answer key intact. It is never written to a page as-is.
 */
final readonly class ProjectedQuestionSet
{
    /**
     * @param  list<ProjectedQuestion>  $questions
     */
    public function __construct(
        private string $ownerType,
        private Id $ownerId,
        private Id $courseId,
        private ?int $passMark,
        private array $questions,
    ) {}

    public function ownerType(): string
    {
        return $this->ownerType;
    }

    public function ownerId(): Id
    {
        return $this->ownerId;
    }

    public function courseId(): Id
    {
        return $this->courseId;
    }

    public function isExam(): bool
    {
        return $this->ownerType === Attempt::EXAM;
    }

    /**
     * The pass mark as a percentage, or null when this set is not graded pass/fail.
     */
    public function passMark(): ?int
    {
        return $this->passMark;
    }

    /**
     * @return list<ProjectedQuestion>
     */
    public function questions(): array
    {
        return $this->questions;
    }

    /**
     * @return list<string>
     */
    public function questionIds(): array
    {
        return array_map(static fn (ProjectedQuestion $question): string => $question->id()->toString(), $this->questions);
    }

    /**
     * @return array<string, string> question id => correct option id
     */
    public function answerKey(): array
    {
        $key = [];

        foreach ($this->questions as $question) {
            $key[$question->id()->toString()] = $question->correctOptionId();
        }

        return $key;
    }

    public function isEmpty(): bool
    {
        return $this->questions === [];
    }
}
