<?php

declare(strict_types=1);

namespace Credentia\Enrollment\Domain\Exception;

use Credentia\Shared\Domain\Exception\DomainRuleViolation;

/**
 * A learner's name is what a certificate shows a third party, so it cannot be
 * blank, endless, or carry control characters.
 */
final class InvalidLearnerName extends \RuntimeException implements DomainRuleViolation
{
    public static function becauseEmpty(): self
    {
        return new self('A learner name cannot be empty.');
    }

    public static function becauseTooLong(int $maxLength): self
    {
        return new self(sprintf('A learner name cannot be longer than %d characters.', $maxLength));
    }

    public static function becauseOfControlCharacters(): self
    {
        return new self('A learner name cannot contain control characters.');
    }

    public function errorCode(): string
    {
        return 'invalid_learner_name';
    }
}
