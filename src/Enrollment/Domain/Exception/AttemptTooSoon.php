<?php

declare(strict_types=1);

namespace Vakproef\Enrollment\Domain\Exception;

use RuntimeException;
use Vakproef\Shared\Domain\Exception\DomainRuleViolation;

/**
 * A failed exam attempt is followed by a pause, and the pause is a domain rule: it is the
 * same number whatever asks, and the sentence names the moment the next attempt opens.
 */
final class AttemptTooSoon extends RuntimeException implements DomainRuleViolation
{
    public static function until(\DateTimeImmutable $retryAt): self
    {
        return new self(sprintf('The next attempt opens at %s.', $retryAt->format(\DATE_ATOM)));
    }

    public function errorCode(): string
    {
        return 'attempt_too_soon';
    }
}
