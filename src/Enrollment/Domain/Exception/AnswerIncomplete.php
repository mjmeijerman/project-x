<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Exception;

use RuntimeException;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;
use Vakproef\Shared\Domain\Exception\RefusalDetails;

/**
 * A submission that leaves a question blank is refused rather than scored: an empty answer
 * is a click that missed, and counting it as wrong would quietly cost the trainee a pass.
 *
 * It names the question, by its position on the page, so the sentence points at the field
 * to look at instead of counting the blanks.
 */
final class AnswerIncomplete extends RuntimeException implements DomainRuleViolation, RefusalDetails
{
    private ?int $question = null;

    public static function forQuestion(int $position): self
    {
        $error = new self(sprintf('No answer was submitted for question %d.', $position));

        $error->question = $position;

        return $error;
    }

    /**
     * @return array<string, string>
     */
    public function details(): array
    {
        return $this->question === null ? [] : ['question' => (string) $this->question];
    }

    public function errorCode(): string
    {
        return 'answer_incomplete';
    }
}
