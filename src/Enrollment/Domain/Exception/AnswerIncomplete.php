<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Exception;

use RuntimeException;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

/**
 * A submission that leaves a question blank is refused rather than scored: an empty answer
 * is a click that missed, and counting it as wrong would quietly cost the trainee a pass.
 */
final class AnswerIncomplete extends RuntimeException implements DomainRuleViolation
{
    /**
     * @param  list<string>  $questionIds
     */
    public static function forQuestions(array $questionIds): self
    {
        return new self(sprintf('No answer was submitted for %d question(s).', count($questionIds)));
    }

    public function errorCode(): string
    {
        return 'answer_incomplete';
    }
}
